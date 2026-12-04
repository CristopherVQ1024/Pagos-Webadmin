<?php

namespace App\Services\Pasarelas;

final class PaypalOrden
{
    // rechazos del medio de pago que devuelve la captura con 422
    private const RECHAZOS = ['INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED', 'PAYER_CANNOT_PAY'];

    // lee la respuesta de capturar o de consultar una orden, las dos traen purchase_units
    public static function leer(RespuestaHttp $r): Resultado
    {
        if ($r->falloRed) {
            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'Sin respuesta de PayPal');
        }

        $d = $r->json();
        $unidad = is_array($d['purchase_units'][0] ?? null) ? $d['purchase_units'][0] : null;

        if ($r->exitosa() && $unidad !== null) {
            $captura = $unidad['payments']['captures'][0] ?? null;

            if (!is_array($captura)) {
                return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'PayPal no devolvió la captura de la orden');
            }

            return self::captura($captura, $unidad['custom_id'] ?? null);
        }

        $problema = self::problema($d);

        if ($r->status === 422 && in_array($problema, self::RECHAZOS, true)) {
            return new Resultado(Resultado::RECHAZADO, mensaje: 'PayPal no aceptó el medio de pago, intenta con otro', detalle: $problema, resumen: Resultado::resumen(null, 'PayPal', $problema));
        }

        // la orden ya se capturo en otra llamada, se deja para revisar y el webhook lo resuelve
        if ($r->status === 422 && $problema === 'ORDER_ALREADY_CAPTURED') {
            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'PayPal indica que la orden ya fue capturada');
        }

        if ($r->status >= 500 || $r->exitosa()) {
            return new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago', detalle: 'Respuesta de PayPal no reconocida, status ' . $r->status);
        }

        return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: Resultado::corto($problema ?? 'PayPal respondió con status ' . $r->status));
    }

    // una captura sola, como la devuelve GET /v2/payments/captures/{id} o dentro de la orden
    public static function captura(array $c, mixed $customId = null): Resultado
    {
        $id = is_string($c['id'] ?? null) ? Resultado::corto($c['id'], 100) : null;
        $estado = is_string($c['status'] ?? null) ? $c['status'] : '';
        $monto = is_array($c['amount'] ?? null) ? self::aCentimos($c['amount']['value'] ?? null) : null;
        $moneda = is_array($c['amount'] ?? null) ? Resultado::corto($c['amount']['currency_code'] ?? null, 3) : null;
        $custom = $c['custom_id'] ?? $customId;
        $intento = is_string($custom) && ctype_digit($custom) ? (int) $custom : null;
        $resumen = Resultado::resumen(null, 'PayPal', $estado);
        $motivo = is_array($c['status_details'] ?? null) ? Resultado::corto($c['status_details']['reason'] ?? null) : null;

        return match ($estado) {
            'COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED' => new Resultado(Resultado::APROBADO, $id, monto: $monto, moneda: $moneda, resumen: $resumen, idIntento: $intento),
            'DECLINED', 'FAILED' => new Resultado(Resultado::RECHAZADO, $id, mensaje: 'PayPal rechazó el pago', detalle: $motivo ?? "Captura en estado $estado", monto: $monto, moneda: $moneda, resumen: $resumen, idIntento: $intento),
            'PENDING' => new Resultado(Resultado::DESCONOCIDO, $id, mensaje: 'Tu pago quedó pendiente de revisión en PayPal', detalle: 'Captura pendiente' . ($motivo ? ": $motivo" : ''), monto: $monto, moneda: $moneda, resumen: $resumen, idIntento: $intento),
            default => new Resultado(Resultado::DESCONOCIDO, $id, mensaje: 'No pudimos confirmar tu pago', detalle: 'Estado de captura no reconocido', idIntento: $intento),
        };
    }

    public static function problema(array $d): ?string
    {
        $problema = $d['details'][0]['issue'] ?? $d['name'] ?? $d['error'] ?? null;

        return is_string($problema) && preg_match('/^[A-Za-z_]{1,60}$/', $problema) ? $problema : null;
    }

    public static function aTexto(int $centimos): string
    {
        return intdiv($centimos, 100) . '.' . str_pad((string) ($centimos % 100), 2, '0', STR_PAD_LEFT);
    }

    // PayPal manda el monto como texto con punto decimal, se lee sin pasar por flotantes
    public static function aCentimos(mixed $valor): ?int
    {
        if (!is_string($valor) || !preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $valor, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
