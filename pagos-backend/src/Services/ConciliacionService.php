<?php

namespace App\Services;

use App\Models\Pago;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Resultado;
use App\Support\ApiError;
use Illuminate\Database\Capsule\Manager as Capsule;

class ConciliacionService
{
    public const ESPERA_PROCESANDO = 120;

    // unico lugar donde un resultado de la pasarela cambia el intento y el cobro
    public function aplicar(int $idIntento, Resultado $r, string $origen): PagoIntento
    {
        $idPago = (int) PagoIntento::where('ID', $idIntento)->value('ID_PAGO');
        $evento = Capsule::connection()->transaction(fn() => $this->transicion($idPago, $idIntento, $r));

        if ($evento !== null) {
            AuditoriaService::registrar($evento['empresa'], null, $evento['accion'], ['pago' => $idPago, 'intento' => $idIntento, 'origen' => $origen]);
        }

        return PagoIntento::findOrFail($idIntento);
    }

    // un intento en procesando mucho tiempo se trata como desconocido
    public function vencerProcesando(PagoIntento $intento): PagoIntento
    {
        if ($intento->C_ESTADO !== 'procesando' || $intento->D_UPDATE >= date('Y-m-d H:i:s', time() - self::ESPERA_PROCESANDO)) {
            return $intento;
        }

        $r = new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'Sin respuesta de la pasarela tras ' . self::ESPERA_PROCESANDO . ' segundos');

        return $this->aplicar((int) $intento->ID, $r, 'espera');
    }

    private function transicion(int $idPago, int $idIntento, Resultado $r): ?array
    {
        $pago = Pago::lockForUpdate()->find($idPago) ?? throw new ApiError('Cobro no encontrado', 404);
        $intento = PagoIntento::lockForUpdate()->find($idIntento) ?? throw new ApiError('Intento no encontrado', 404);
        $actual = $intento->C_ESTADO;
        $aprobado = $r->estado === Resultado::APROBADO;

        if (in_array($actual, ['aprobado', 'devuelto'], true) || (!$aprobado && !in_array($actual, ['iniciado', 'procesando', 'desconocido'], true))) {
            return null;
        }

        $motivoPrevio = "Cobro sin confirmar en el intento $idIntento";
        $liberar = $pago->C_REVISAR_MOTIVO === $motivoPrevio && $r->estado !== Resultado::DESCONOCIDO;
        $datos = ['C_MENSAJE' => Resultado::corto($r->mensaje), 'C_DETALLE' => Resultado::corto($r->detalle), 'C_RESUMEN' => $r->resumen ?: null];

        if ($r->referencia !== null) {
            $datos['C_REFERENCIA_PASARELA'] = Resultado::corto($r->referencia, 100);
        }

        $cambios = $liberar ? ['F_REVISAR' => 0, 'C_REVISAR_MOTIVO' => null] : [];
        $accion = null;

        if ($aprobado && (($r->monto !== null && $r->monto !== (int) $intento->N_MONTO) || ($r->moneda !== null && $r->moneda !== $intento->C_MONEDA))) {
            $intento->update(['C_ESTADO' => 'error', 'C_DETALLE' => 'Monto distinto al esperado', 'C_MENSAJE' => 'No se pudo confirmar el pago'] + $datos);
            $pago->update(['F_REVISAR' => 1, 'C_REVISAR_MOTIVO' => "Monto distinto al esperado en el intento $idIntento"]);

            return ['empresa' => (int) $pago->ID_EMPRESA, 'accion' => 'pago_monto_distinto'];
        }

        switch ($r->estado) {
            case Resultado::APROBADO:
                $intento->update(['C_ESTADO' => 'aprobado', 'C_AUTORIZACION' => Resultado::corto($r->autorizacion, 40)] + $datos);
                $accion = 'pago_aprobado';

                if (in_array($pago->C_ESTADO, ['pendiente', 'fallido'], true)) {
                    $cambios += ['C_ESTADO' => 'pagado', 'C_PASARELA' => $intento->C_PASARELA, 'ID_INTENTO_PAGADO' => $idIntento, 'D_PAGADO' => date('Y-m-d H:i:s')];
                } else {
                    $cambios = ['F_REVISAR' => 1, 'C_REVISAR_MOTIVO' => "Cobro adicional aprobado en el intento $idIntento, devuélvelo"];
                    $accion = 'pago_cobro_adicional';
                }

                break;
            case Resultado::RECHAZADO:
                $intento->update(['C_ESTADO' => 'rechazado'] + $datos);
                $cambios += $pago->C_ESTADO === 'pendiente' ? ['C_ESTADO' => 'fallido'] : [];

                break;
            case Resultado::DESCONOCIDO:
                $intento->update(['C_ESTADO' => 'desconocido'] + $datos);
                $cambios = ['F_REVISAR' => 1, 'C_REVISAR_MOTIVO' => $motivoPrevio];
                $accion = 'pago_sin_confirmar';

                break;
            case Resultado::REQUIERE_ACCION:
                $intento->update(['C_ESTADO' => 'iniciado', 'C_RESUMEN' => ['accion' => $r->accion]] + $datos);

                break;
            default:
                $intento->update(['C_ESTADO' => 'error'] + $datos);
        }

        if ($cambios) {
            $pago->update($cambios);
        }

        return $accion === null ? null : ['empresa' => (int) $pago->ID_EMPRESA, 'accion' => $accion];
    }
}
