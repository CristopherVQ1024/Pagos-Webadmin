<?php

namespace App\Services\Pasarelas;

final class NiubizAutorizacion
{
    private const CODIGOS_APROBADOS = ['000', '010'];

    public static function leer(RespuestaHttp $r): Resultado
    {
        if ($r->falloRed || $r->status >= 500) {
            return self::desconocido('Sin respuesta de Niubiz, status ' . $r->status);
        }

        $d = $r->json();

        if ($r->status === 406) {
            return self::desconocido('Niubiz recibió la misma petición más de una vez');
        }

        if ($r->status === 200) {
            return self::cuerpo($d, is_array($d['dataMap'] ?? null) ? $d['dataMap'] : []);
        }

        if ($r->status === 400 && is_array($d['data'] ?? null) && isset($d['data']['ACTION_CODE'])) {
            return self::cuerpo($d, $d['data']);
        }

        if ($r->status === 400) {
            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: Resultado::corto($d['errorMessage'] ?? 'Niubiz rechazó la petición'));
        }

        return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'Niubiz respondió con status ' . $r->status);
    }

    private static function cuerpo(array $d, array $mapa): Resultado
    {
        $estado = $mapa['STATUS'] ?? null;
        $codigo = (string) ($mapa['ACTION_CODE'] ?? '');

        if ($estado === 'Authorized' && in_array($codigo, self::CODIGOS_APROBADOS, true)) {
            $orden = is_array($d['order'] ?? null) ? $d['order'] : [];
            $importe = $orden['authorizedAmount'] ?? $mapa['AMOUNT'] ?? null;

            return new Resultado(
                Resultado::APROBADO,
                Resultado::corto($mapa['TRANSACTION_ID'] ?? $orden['transactionId'] ?? null, 100),
                Resultado::corto($mapa['AUTHORIZATION_CODE'] ?? $orden['authorizationCode'] ?? null, 40),
                monto: is_numeric($importe) ? NiubizPasarela::aCentimos($importe) : null,
                moneda: Resultado::corto($orden['currency'] ?? null, 3),
                resumen: Resultado::resumen($mapa['CARD'] ?? null, $mapa['BRAND'] ?? null, $codigo),
            );
        }

        if ($estado === null || $codigo === '') {
            return self::desconocido('Respuesta de Niubiz no reconocida');
        }

        return new Resultado(
            Resultado::RECHAZADO,
            Resultado::corto($mapa['TRANSACTION_ID'] ?? null, 100),
            mensaje: 'El banco rechazó el pago, prueba con otra tarjeta',
            detalle: Resultado::corto("Código $codigo: " . ($mapa['ACTION_DESCRIPTION'] ?? $estado)),
            resumen: Resultado::resumen($mapa['CARD'] ?? null, $mapa['BRAND'] ?? null, $codigo),
        );
    }

    private static function desconocido(string $detalle): Resultado
    {
        return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: $detalle);
    }
}
