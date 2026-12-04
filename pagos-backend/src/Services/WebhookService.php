<?php

namespace App\Services;

use App\Models\Credencial;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Catalogo;
use App\Services\Pasarelas\EventoWebhook;
use App\Services\Pasarelas\Pasarela;
use App\Services\Pasarelas\Resultado;
use App\Support\ApiError;
use App\Support\Limite;
use App\Support\Redactar;
use Illuminate\Database\Capsule\Manager as Capsule;

// el aviso de la pasarela no se cree: solo dice que referencia mirar y el estado se pide a la pasarela con nuestras llaves
class WebhookService
{
    private const MAX_CUERPO = 262144;
    private const TABLA = 'T_WEBHOOK_EVENTOS';

    private ConciliacionService $conciliacion;

    public function __construct()
    {
        $this->conciliacion = new ConciliacionService();
    }

    /** @return array{0: int, 1: array} codigo http y respuesta */
    public function recibir(string $idPasarela, string $clave, string $crudo, string $ip): array
    {
        Limite::golpe('webhook', $ip, 300, 60);

        $credencial = preg_match('/^[a-f0-9]{32}$/', $clave)
            ? Credencial::where('C_WEBHOOK_CLAVE', $clave)->where('C_PASARELA', $idPasarela)->first()
            : null;
        $pasarela = $credencial ? Catalogo::obtener($idPasarela) : null;

        if (!$credencial || !$pasarela->capacidades()['webhook']) {
            throw new ApiError('Webhook no encontrado', 404);
        }

        if (strlen($crudo) > self::MAX_CUERPO) {
            throw new ApiError('El aviso es demasiado grande', 413);
        }

        $cuerpo = json_decode($crudo, true);
        $evento = is_array($cuerpo) ? $pasarela->interpretarWebhook($cuerpo) : null;

        if ($evento === null) {
            throw new ApiError('Aviso no reconocido', 400);
        }

        $fila = $this->registrar($credencial, $evento);

        if (in_array($fila->C_ESTADO, ['procesado', 'ignorado'], true)) {
            return [200, ['estado' => $fila->C_ESTADO, 'repetido' => true]];
        }

        [$estado, $detalle] = $this->procesar($credencial, $pasarela, $evento);
        Capsule::table(self::TABLA)->where('ID', $fila->ID)->update([
            'C_ESTADO' => $estado,
            'C_DETALLE' => Resultado::corto($detalle),
            'D_PROCESADO' => $estado === 'error' ? null : date('Y-m-d H:i:s'),
        ]);

        // con error la pasarela reintenta el aviso mas tarde
        return [$estado === 'error' ? 503 : 200, ['estado' => $estado]];
    }

    // un mismo evento puede llegar varias veces, se guarda una sola vez por credencial
    private function registrar(Credencial $c, EventoWebhook $e): object
    {
        $tabla = Capsule::table(self::TABLA);
        $tabla->insertOrIgnore([
            'ID_EMPRESA' => $c->ID_EMPRESA,
            'ID_CREDENCIAL' => $c->ID,
            'C_PASARELA' => $c->C_PASARELA,
            'C_EVENTO_ID' => $e->id,
            'C_TIPO' => $e->tipo,
            'C_REFERENCIA' => $e->referencia !== null ? mb_substr($e->referencia, 0, 100) : null,
        ]);

        $donde = Capsule::table(self::TABLA)->where('ID_CREDENCIAL', $c->ID)->where('C_EVENTO_ID', $e->id);
        (clone $donde)->update(['N_INTENTOS' => Capsule::raw('LEAST(N_INTENTOS + 1, 255)')]);

        return $donde->first();
    }

    /** @return array{0: string, 1: string} */
    private function procesar(Credencial $c, Pasarela $pasarela, EventoWebhook $e): array
    {
        if (!$e->relevante || $e->referencia === null) {
            return ['ignorado', 'Evento que no cambia cobros'];
        }

        try {
            $r = $pasarela->consultar((new CredencialService())->llaves($c), $e->referencia);
        } catch (\Throwable $ex) {
            if (!$ex instanceof ApiError) {
                error_log(Redactar::texto(sprintf('Webhook %s %s:%d', substr($ex->getMessage(), 0, 300), $ex->getFile(), $ex->getLine())));
            }

            return ['error', 'No se pudo consultar la pasarela'];
        }

        if ($r->estado === Resultado::ERROR) {
            return ['error', $r->detalle ?? 'La pasarela no confirmó el estado'];
        }

        $intento = $this->intento($c, $e->referencia, $r);

        if ($intento === null) {
            return ['ignorado', 'El cobro no pertenece a este sistema'];
        }

        if (!in_array($r->estado, [Resultado::APROBADO, Resultado::RECHAZADO], true)) {
            return ['ignorado', "Intento {$intento->ID} todavía sin estado final"];
        }

        $intento = $this->conciliacion->aplicar((int) $intento->ID, $r, 'webhook');

        return ['procesado', "Intento {$intento->ID} {$intento->C_ESTADO}"];
    }

    // el intento sale de lo que respondio la pasarela, nunca del cuerpo del aviso
    private function intento(Credencial $c, string $referencia, Resultado $r): ?PagoIntento
    {
        $base = fn() => PagoIntento::where('ID_CREDENCIAL', $c->ID)->where('C_PASARELA', $c->C_PASARELA);
        $intento = $r->idIntento !== null
            ? $base()->find($r->idIntento)
            : $base()->where('C_REFERENCIA_PASARELA', $referencia)->first();

        // un intento que ya tiene otro cargo no se pisa con este
        $propia = $intento?->C_REFERENCIA_PASARELA;

        return $intento !== null && ($propia === null || $propia === $referencia || $propia === $r->referencia) ? $intento : null;
    }
}
