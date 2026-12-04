<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Pago;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Cobro;

class ArmadoCobro
{
    public static function desde(Pago $pago, PagoIntento $intento, Empresa $empresa, string $ip): Cobro
    {
        return new Cobro(
            (int) $intento->ID,
            (int) $pago->ID,
            $pago->C_CODIGO,
            (int) $intento->N_MONTO,
            $intento->C_MONEDA,
            $pago->C_CONCEPTO,
            (string) $intento->C_CORREO_PAGADOR,
            $ip,
            $empresa->C_NOMBRE,
            $pago->C_AMBIENTE,
            rtrim($_ENV['API_URL_PUBLICA'], '/') . "/publico/pagos/{$pago->C_CODIGO}/intentos/{$intento->ID}/retorno",
            self::volver($pago, $empresa, (int) $intento->ID),
        );
    }

    public static function volver(Pago $pago, Empresa $empresa, int $idIntento): string
    {
        return PagoFormato::url($pago, $empresa->C_SLUG) . "?intento=$idIntento";
    }
}
