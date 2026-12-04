<?php

namespace App\Services\Pasarelas;

final class CulqiCargo
{
    public static function leer(RespuestaHttp $r): Resultado
    {
        if ($r->falloRed) {
            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'Sin respuesta de Culqi');
        }

        $d = $r->json();
        $objeto = $d['object'] ?? null;

        if ($r->status === 200 && ($d['action_code'] ?? null) === 'REVIEW') {
            return new Resultado(Resultado::REQUIERE_ACCION, mensaje: Resultado::corto($d['user_message'] ?? 'Tu banco necesita validar el pago'), accion: ['tipo' => 'culqi_3ds']);
        }

        if ($objeto === 'charge' && $r->exitosa() && is_string($d['id'] ?? null)) {
            return self::cargo($d);
        }

        if ($objeto === 'error') {
            return self::error($d);
        }

        if ($r->status >= 500 || $r->exitosa()) {
            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'Respuesta de Culqi no reconocida, status ' . $r->status);
        }

        return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'Respuesta de Culqi no reconocida, status ' . $r->status);
    }

    private static function cargo(array $d): Resultado
    {
        $salida = is_array($d['outcome'] ?? null) ? $d['outcome'] : [];
        $tipo = $salida['type'] ?? 'venta_exitosa';
        $fuente = is_array($d['source'] ?? null) ? $d['source'] : [];
        $marca = is_array($fuente['iin'] ?? null) ? ($fuente['iin']['card_brand'] ?? null) : null;
        $metadata = is_array($d['metadata'] ?? null) ? $d['metadata'] : [];
        $intento = isset($metadata['intento']) && ctype_digit((string) $metadata['intento']) ? (int) $metadata['intento'] : null;
        $aprobado = in_array($tipo, ['venta_exitosa', 'succesfull_request'], true);

        return new Resultado(
            $aprobado ? Resultado::APROBADO : Resultado::RECHAZADO,
            Resultado::corto($d['id'], 100),
            Resultado::corto($d['authorization_code'] ?? $d['reference_code'] ?? null, 40),
            Resultado::corto($salida['user_message'] ?? null),
            Resultado::corto($salida['merchant_message'] ?? null),
            isset($d['amount']) && is_numeric($d['amount']) ? (int) $d['amount'] : null,
            Resultado::corto($d['currency_code'] ?? $d['currency'] ?? null, 3),
            Resultado::resumen($fuente['card_number'] ?? null, $marca, $salida['code'] ?? null),
            idIntento: $intento,
        );
    }

    private static function error(array $d): Resultado
    {
        $tipo = $d['type'] ?? '';
        $detalle = Resultado::corto(trim(($d['merchant_message'] ?? '') . ' ' . ($d['decline_code'] ?? '')));

        if ($tipo === 'card_error') {
            return new Resultado(Resultado::RECHAZADO, Resultado::corto($d['charge_id'] ?? null, 100), mensaje: Resultado::corto($d['user_message'] ?? 'Tu tarjeta fue rechazada, prueba con otra'), detalle: $detalle, resumen: Resultado::resumen(null, null, $d['decline_code'] ?? null));
        }

        if ($tipo === 'api_error') {
            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: $detalle ?? 'Error del servidor de Culqi');
        }

        return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: $detalle ?? 'Culqi respondió con un error');
    }
}
