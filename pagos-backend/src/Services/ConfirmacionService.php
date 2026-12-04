<?php

namespace App\Services;

use App\Models\Credencial;
use App\Models\Empresa;
use App\Models\Pago;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Catalogo;
use App\Services\Pasarelas\Resultado;
use App\Support\ApiError;
use App\Support\Limite;
use App\Support\Redactar;
use Illuminate\Database\Capsule\Manager as Capsule;

class ConfirmacionService
{
    private const CAMPOS_RETORNO = ['token', 'transactionToken', 'channel', 'customerEmail'];

    private CheckoutService $checkout;
    private ConciliacionService $conciliacion;

    public function __construct()
    {
        $this->checkout = new CheckoutService();
        $this->conciliacion = new ConciliacionService();
    }

    public function confirmar(string $codigo, int $idIntento, array $b, string $ip): array
    {
        Limite::golpe('publico_confirmar', $ip, 30, 3600);
        $token = $b['token'] ?? null;

        if (!is_string($token) || trim($token) === '' || strlen($token) > 4000) {
            throw new ApiError('Falta el dato de pago');
        }

        $datos = ['token' => trim($token)];

        if (isset($b['autenticacion'])) {
            if (!is_array($b['autenticacion'])) {
                throw new ApiError('La autenticación no es válida');
            }

            $datos['autenticacion'] = $b['autenticacion'];
        }

        $intento = $this->procesar($codigo, $idIntento, $datos, $ip, 'confirmar');

        return ['pago' => $this->checkout->presentar(Pago::findOrFail($intento->ID_PAGO), $intento), 'intento' => PagoFormato::intentoPublico($intento)];
    }

    // vuelve a la pagina del cliente pase lo que pase, la direccion sale de la base
    public function retorno(string $codigo, int $idIntento, array $b, string $ip): string
    {
        $pago = $this->checkout->pago($codigo);
        PagoIntento::where('ID_PAGO', $pago->ID)->find($idIntento) ?? throw new ApiError('Intento no encontrado', 404);
        $datos = [];

        foreach (self::CAMPOS_RETORNO as $campo) {
            if (is_string($b[$campo] ?? null) && $b[$campo] !== '' && strlen($b[$campo]) <= 4000) {
                $datos[$campo] = $b[$campo];
            }
        }

        try {
            if (isset($datos['token']) || isset($datos['transactionToken'])) {
                Limite::golpe('publico_confirmar', $ip, 30, 3600);
                $this->procesar($codigo, $idIntento, $datos, $ip, 'retorno');
            }
        } catch (\Throwable $e) {
            if (!$e instanceof ApiError) {
                error_log(Redactar::texto(sprintf('Retorno %s %s:%d', substr($e->getMessage(), 0, 300), $e->getFile(), $e->getLine())));
            }
        }

        return ArmadoCobro::volver($pago, $this->checkout->empresa($pago), $idIntento);
    }

    private function procesar(string $codigo, int $idIntento, array $datos, string $ip, string $origen): PagoIntento
    {
        [$pago, $intento] = Capsule::connection()->transaction(function () use ($codigo, $idIntento) {
            $pago = Pago::where('C_CODIGO', $codigo)->lockForUpdate()->first() ?? throw new ApiError('Cobro no encontrado', 404);
            $intento = PagoIntento::where('ID_PAGO', $pago->ID)->lockForUpdate()->find($idIntento) ?? throw new ApiError('Intento no encontrado', 404);

            if ($intento->C_ESTADO !== 'iniciado' || $intento->D_EXPIRA < date('Y-m-d H:i:s') || !in_array($pago->C_ESTADO, ['pendiente', 'fallido'], true)) {
                throw new ApiError('Este intento ya no está disponible', 409);
            }

            $intento->update(['C_ESTADO' => 'procesando']);

            return [$pago, $intento];
        });

        return $this->conciliacion->aplicar((int) $intento->ID, $this->cobrar($pago, $intento, $datos, $ip), $origen);
    }

    // un error antes de llamar a la pasarela no cobra, uno despues se toma como desconocido
    private function cobrar(Pago $pago, PagoIntento $intento, array $datos, string $ip): Resultado
    {
        try {
            $llaves = (new CredencialService())->llaves(Credencial::findOrFail($intento->ID_CREDENCIAL));
            $pasarela = Catalogo::obtener($intento->C_PASARELA);
            $cobro = ArmadoCobro::desde($pago, $intento, $this->checkout->empresa($pago), $ip);
        } catch (\Throwable $e) {
            error_log(Redactar::texto(sprintf('Cobro %s %s:%d', substr($e->getMessage(), 0, 300), $e->getFile(), $e->getLine())));

            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'La conexión con la pasarela no está disponible');
        }

        try {
            return $pasarela->confirmarCobro($llaves, $cobro, $datos);
        } catch (ApiError $e) {
            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: Resultado::corto($e->getMessage()));
        } catch (\Throwable $e) {
            error_log(Redactar::texto(sprintf('Cobro %s %s:%d', substr($e->getMessage(), 0, 300), $e->getFile(), $e->getLine())));

            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'Falla al comunicarse con la pasarela');
        }
    }
}
