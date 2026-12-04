<?php

namespace App\Services\Pasarelas;

use App\Support\ApiError;

final class CulqiPasarela implements Pasarela
{
    use RevisaCampos;

    private const ID_CARGO = '/^chr_(test|live)_[A-Za-z0-9]+$/';
    private const CAMPOS_3DS = ['xid', 'cavv', 'directoryServerTransactionId', 'eci', 'protocolVersion'];

    public function __construct(private readonly ClienteHttp $http)
    {
    }

    public function id(): string
    {
        return 'culqi';
    }

    public function nombre(): string
    {
        return 'Culqi';
    }

    public function flujo(): string
    {
        return 'token';
    }

    public function capacidades(): array
    {
        return ['devolucion' => true, 'webhook' => true, 'minimos' => ['PEN' => 600, 'USD' => 300]];
    }

    public function campos(): array
    {
        return [
            [
                'clave' => 'llave_publica',
                'etiqueta' => 'Llave pública',
                'secreto' => false,
                'obligatorio' => true,
                'patron' => '^pk_(test|live)_[A-Za-z0-9]{8,}$',
                'ayuda' => 'Se muestra en el panel de Culqi, en Desarrollo y API Keys.',
                'ejemplo' => 'pk_test_xxxxxxxxxxxxxxxx',
            ],
            [
                'clave' => 'llave_secreta',
                'etiqueta' => 'Llave secreta',
                'secreto' => true,
                'obligatorio' => true,
                'patron' => '^sk_(test|live)_[A-Za-z0-9]{8,}$',
                'ayuda' => 'Está en el mismo lugar, con la opción Ver. No la compartas con nadie.',
                'ejemplo' => 'sk_test_xxxxxxxxxxxxxxxx',
            ],
        ];
    }

    public function guia(): array
    {
        return [
            'enlace' => 'https://docs.culqi.com/es/documentacion/pagos-online/llaves',
            'pasos' => [
                'Ingresa al panel de Culqi con tu usuario y clave. Las llaves de pruebas están en el panel de integración, con el mismo usuario.',
                'Entra a Desarrollo y luego a API Keys.',
                'Copia la llave pública y, con la opción Ver, la llave secreta.',
                'Usa las llaves de pruebas en el ambiente de pruebas y las de producción en el de producción.',
            ],
            'webhook' => [
                'pasos' => [
                    'Entra a CulqiPanel con el comercio de CulqiOnline, no con el de CulqiLink.',
                    'En el menú de la izquierda abre Desarrollo y luego Webhooks.',
                    'Pulsa Crear Webhook y elige el producto CulqiOnline.',
                    'Elige el recurso charge, la acción creation y el resultado succeeded.',
                    'Pega la dirección que aparece arriba en URL, deja Activar autenticación apagado y pulsa Crear.',
                    'Crea un segundo webhook igual, pero con el resultado failed.',
                ],
                'eventos' => ['charge.creation.succeeded', 'charge.creation.failed'],
            ],
        ];
    }

    public function monedas(array $publico): array
    {
        return ['PEN', 'USD'];
    }

    public function revisarFormato(array $publico, array $secreto, string $ambiente): void
    {
        $this->revisarCampos($publico, $secreto);
        $marca = $ambiente === 'produccion' ? 'live' : 'test';

        if (!str_starts_with($publico['llave_publica'], "pk_{$marca}_") || !str_starts_with($secreto['llave_secreta'], "sk_{$marca}_")) {
            throw new ApiError($ambiente === 'produccion'
                ? 'Para producción usa las llaves que empiezan con pk_live_ y sk_live_'
                : 'Para pruebas usa las llaves que empiezan con pk_test_ y sk_test_');
        }
    }

    public function validarCredenciales(Llaves $llaves): void
    {
        $r = $this->http->enviar('GET', $this->api('/events?limit=1'), $this->cabeceras($llaves));

        if ($r->exitosa()) {
            return;
        }

        if (in_array($r->status, [401, 403], true)) {
            throw new ApiError('Culqi no aceptó la llave secreta');
        }

        throw new ApiError('No se pudo conectar con Culqi, intenta de nuevo en un momento', 502);
    }

    public function prepararCheckout(Llaves $llaves, Cobro $cobro): array
    {
        return [
            'simulado' => false,
            'script' => $_ENV['CULQI_CHECKOUT_JS'] ?? 'https://js.culqi.com/checkout-js',
            'llave_publica' => $llaves->publico['llave_publica'],
            'titulo' => $cobro->comercio,
            'descripcion' => $cobro->concepto,
            'monto' => $cobro->monto,
            'moneda' => $cobro->moneda,
            'correo' => $cobro->correo,
        ];
    }

    public function confirmarCobro(Llaves $llaves, Cobro $cobro, array $datos): Resultado
    {
        $token = $datos['token'] ?? null;

        if (!is_string($token) || $token === '') {
            return new Resultado(Resultado::ERROR, mensaje: 'No llegó el dato de la tarjeta, intenta de nuevo', detalle: 'Falta el token de Culqi');
        }

        $cuerpo = [
            'amount' => $cobro->monto,
            'currency_code' => $cobro->moneda,
            'email' => $cobro->correo,
            'source_id' => $token,
            'capture' => true,
            'metadata' => ['pago' => (string) $cobro->idPago, 'intento' => (string) $cobro->idIntento, 'empresa' => (string) $llaves->idEmpresa],
        ];
        $descripcion = mb_substr($cobro->concepto, 0, 80);

        if (mb_strlen($descripcion) >= 5) {
            $cuerpo['description'] = $descripcion;
        }

        if ($auth = $this->autenticacion($datos['autenticacion'] ?? null)) {
            $cuerpo['authentication_3DS'] = $auth;
        }

        $r = $this->http->enviar('POST', $this->api('/charges'), $this->cabeceras($llaves), json_encode($cuerpo, JSON_UNESCAPED_UNICODE));

        return CulqiCargo::leer($r);
    }

    public function consultar(Llaves $llaves, string $referencia): Resultado
    {
        if (!preg_match(self::ID_CARGO, $referencia)) {
            return new Resultado(Resultado::ERROR, $referencia, detalle: 'Referencia de cargo no válida');
        }

        $r = $this->http->enviar('GET', $this->api('/charges/' . $referencia), $this->cabeceras($llaves));

        if ($r->status === 404) {
            return new Resultado(Resultado::ERROR, $referencia, detalle: 'Cargo no encontrado en Culqi');
        }

        if (!$r->exitosa()) {
            throw new ApiError('No se pudo consultar el cargo en Culqi', 502);
        }

        return CulqiCargo::leer($r);
    }

    public function devolver(Llaves $llaves, Cobro $cobro, string $referencia, string $motivo): Resultado
    {
        $cuerpo = ['amount' => $cobro->monto, 'charge_id' => $referencia, 'reason' => 'solicitud_comprador'];
        $r = $this->http->enviar('POST', $this->api('/refunds'), $this->cabeceras($llaves), json_encode($cuerpo));
        $d = $r->json();

        if ($r->falloRed || $r->status >= 500) {
            throw new ApiError('No se pudo confirmar con Culqi, revisa su panel antes de reintentar', 502);
        }

        if ($r->exitosa() && ($d['object'] ?? '') === 'refund') {
            $estado = mb_strtolower((string) ($d['status'] ?? 'completa'));

            if ($estado !== 'rechazado') {
                return new Resultado(Resultado::APROBADO, Resultado::corto($d['id'] ?? null, 100), monto: $cobro->monto, moneda: $cobro->moneda);
            }
        }

        return new Resultado(Resultado::RECHAZADO, mensaje: 'Culqi no aceptó la devolución', detalle: Resultado::corto($d['merchant_message'] ?? $d['user_message'] ?? 'Devolución rechazada'));
    }

    public function interpretarWebhook(array $cuerpo): ?EventoWebhook
    {
        $id = $cuerpo['id'] ?? null;
        $tipo = $cuerpo['type'] ?? null;

        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $id) || !is_string($tipo) || $tipo === '') {
            return null;
        }

        $data = $cuerpo['data'] ?? [];
        $data = is_string($data) ? json_decode($data, true) : $data;
        $referencia = is_array($data) && is_string($data['id'] ?? null) && preg_match(self::ID_CARGO, $data['id']) ? $data['id'] : null;

        return new EventoWebhook($id, mb_substr($tipo, 0, 80), $referencia, str_starts_with($tipo, 'charge.') && $referencia !== null);
    }

    private function autenticacion(mixed $datos): array
    {
        if (!is_array($datos)) {
            return [];
        }

        $auth = [];

        foreach (self::CAMPOS_3DS as $clave) {
            if (isset($datos[$clave]) && is_scalar($datos[$clave])) {
                $auth[$clave] = (string) $datos[$clave];
            }
        }

        return $auth;
    }

    private function api(string $ruta): string
    {
        return rtrim($_ENV['CULQI_API_URL'] ?? 'https://api.culqi.com/v2', '/') . $ruta;
    }

    private function cabeceras(Llaves $llaves): array
    {
        return ['Authorization' => 'Bearer ' . $llaves->secreto['llave_secreta'], 'Content-Type' => 'application/json'];
    }
}
