<?php

namespace App\Services\Pasarelas;

use App\Support\ApiError;

final class PaypalPasarela implements Pasarela
{
    use RevisaCampos;

    // los ids de orden y de captura son 17 caracteres en mayuscula, se deja margen
    private const ID = '/^[A-Z0-9]{10,40}$/';

    private array $accesos = [];

    public function __construct(private readonly ClienteHttp $http)
    {
    }

    public function id(): string
    {
        return 'paypal';
    }

    public function nombre(): string
    {
        return 'PayPal';
    }

    // el front recibe la orden en el checkout y envia su id como token al confirmar
    public function flujo(): string
    {
        return 'token';
    }

    public function capacidades(): array
    {
        return ['devolucion' => true, 'webhook' => true, 'minimos' => ['USD' => 100]];
    }

    public function campos(): array
    {
        return [
            [
                'clave' => 'client_id',
                'etiqueta' => 'Client ID',
                'secreto' => false,
                'obligatorio' => true,
                'patron' => '^[A-Za-z0-9_\-]{20,128}$',
                'ayuda' => 'Está en developer.paypal.com, en Apps & Credentials, dentro de tu app.',
                'ejemplo' => 'AcVb3xxxxxxxxxxxxxxxxxxxxxxxxxxx',
            ],
            [
                'clave' => 'client_secret',
                'etiqueta' => 'Secret',
                'secreto' => true,
                'obligatorio' => true,
                'patron' => '^[A-Za-z0-9_\-]{20,128}$',
                'ayuda' => 'Está en la misma app, debajo del Client ID. No lo compartas con nadie.',
                'ejemplo' => 'EKx9xxxxxxxxxxxxxxxxxxxxxxxxxxxx',
            ],
        ];
    }

    public function guia(): array
    {
        return [
            'enlace' => 'https://developer.paypal.com/api/rest/#1-get-client-id-and-client-secret',
            'pasos' => [
                'Necesitas una cuenta PayPal Business. Ingresa con ella a developer.paypal.com.',
                'Ve a Apps & Credentials. Arriba eliges Sandbox para pruebas o Live para producción.',
                'Crea una app de tipo Merchant o abre la que ya tienes.',
                'Copia el Client ID y el Secret. Las llaves de Sandbox van en pruebas y las de Live en producción.',
                'PayPal no cobra en soles, así que solo aparecerá en los cobros en dólares.',
            ],
            'webhook' => [
                'pasos' => [
                    'En developer.paypal.com abre tu app, en el mismo ambiente que estas llaves.',
                    'Baja hasta Webhooks y elige Add Webhook.',
                    'Pega la dirección que aparece arriba, marca los eventos de abajo y guarda.',
                ],
                'eventos' => ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.REVERSED'],
            ],
        ];
    }

    public function monedas(array $publico): array
    {
        return ['USD'];
    }

    public function revisarFormato(array $publico, array $secreto, string $ambiente): void
    {
        $this->revisarCampos($publico, $secreto);
    }

    public function validarCredenciales(Llaves $llaves): void
    {
        $this->acceso($llaves);
    }

    public function prepararCheckout(Llaves $llaves, Cobro $cobro): array
    {
        if ($cobro->moneda !== 'USD') {
            throw new ApiError('PayPal solo cobra en dólares', 422);
        }

        $cuerpo = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $cobro->codigoPago,
                'custom_id' => (string) $cobro->idIntento,
                'invoice_id' => "{$cobro->codigoPago}-{$cobro->idIntento}",
                'description' => mb_substr($cobro->concepto, 0, 127),
                'amount' => ['currency_code' => $cobro->moneda, 'value' => PaypalOrden::aTexto($cobro->monto)],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => mb_substr($cobro->comercio, 0, 127),
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'PAY_NOW',
                'return_url' => $cobro->urlRetorno,
                'cancel_url' => $cobro->urlVolver,
            ]]],
        ];
        $r = $this->http->enviar('POST', $this->api($llaves, '/v2/checkout/orders'), $this->cabeceras($this->acceso($llaves), "orden-{$cobro->codigoPago}-{$cobro->idIntento}"), json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $orden = $r->json()['id'] ?? null;

        if (!$r->exitosa() || !is_string($orden) || !preg_match(self::ID, $orden)) {
            throw new ApiError('No se pudo iniciar el pago con PayPal, intenta de nuevo', 502);
        }

        return [
            'simulado' => false,
            'script' => $this->script($llaves->ambiente),
            'client_id' => $llaves->publico['client_id'],
            'order_id' => $orden,
            'monto' => $cobro->monto,
            'moneda' => $cobro->moneda,
        ];
    }

    public function confirmarCobro(Llaves $llaves, Cobro $cobro, array $datos): Resultado
    {
        $orden = $datos['token'] ?? null;

        if (!is_string($orden) || !preg_match(self::ID, $orden)) {
            return new Resultado(Resultado::ERROR, mensaje: 'No llegó la orden de PayPal, intenta de nuevo', detalle: 'Falta el id de la orden de PayPal');
        }

        try {
            $acceso = $this->acceso($llaves);
        } catch (ApiError) {
            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'No se obtuvo el acceso de PayPal');
        }

        // antes de capturar se revisa que la orden sea de este intento, asi nadie confirma con otra orden
        $r = $this->http->enviar('GET', $this->api($llaves, "/v2/checkout/orders/$orden"), $this->cabeceras($acceso));

        if ($r->falloRed || $r->status >= 500) {
            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'PayPal no respondió al revisar la orden');
        }

        $d = $r->json();

        if (!$r->exitosa() || ($d['purchase_units'][0]['custom_id'] ?? null) !== (string) $cobro->idIntento) {
            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'La orden de PayPal no corresponde a este intento');
        }

        $estado = $d['status'] ?? null;

        if ($estado === 'COMPLETED') {
            return PaypalOrden::leer($r);
        }

        if ($estado !== 'APPROVED') {
            return new Resultado(Resultado::ERROR, mensaje: 'El pago no se aprobó en PayPal, intenta de nuevo', detalle: Resultado::corto('Orden en estado ' . (is_string($estado) ? $estado : 'desconocido')));
        }

        $c = $this->http->enviar('POST', $this->api($llaves, "/v2/checkout/orders/$orden/capture"), $this->cabeceras($acceso, "captura-{$cobro->codigoPago}-{$cobro->idIntento}"), '{}');

        return PaypalOrden::leer($c);
    }

    public function consultar(Llaves $llaves, string $referencia): Resultado
    {
        if (!preg_match(self::ID, $referencia)) {
            return new Resultado(Resultado::ERROR, $referencia, detalle: 'Referencia de captura no válida');
        }

        $r = $this->http->enviar('GET', $this->api($llaves, "/v2/payments/captures/$referencia"), $this->cabeceras($this->acceso($llaves)));

        if ($r->status === 404) {
            return new Resultado(Resultado::ERROR, $referencia, detalle: 'Captura no encontrada en PayPal');
        }

        if (!$r->exitosa()) {
            throw new ApiError('No se pudo consultar la captura en PayPal', 502);
        }

        return PaypalOrden::captura($r->json());
    }

    public function devolver(Llaves $llaves, Cobro $cobro, string $referencia, string $motivo): Resultado
    {
        if (!preg_match(self::ID, $referencia)) {
            throw new ApiError('Referencia de PayPal no válida');
        }

        $cuerpo = ['amount' => ['currency_code' => $cobro->moneda, 'value' => PaypalOrden::aTexto($cobro->monto)]];

        if (($nota = Resultado::corto($motivo)) !== null) {
            $cuerpo['note_to_payer'] = $nota;
        }

        $r = $this->http->enviar('POST', $this->api($llaves, "/v2/payments/captures/$referencia/refund"), $this->cabeceras($this->acceso($llaves), "devolucion-{$cobro->codigoPago}-{$cobro->idIntento}"), json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
        $d = $r->json();

        if ($r->falloRed || $r->status >= 500) {
            throw new ApiError('No se pudo confirmar con PayPal, revisa su panel antes de reintentar', 502);
        }

        if ($r->exitosa() && in_array($d['status'] ?? null, ['COMPLETED', 'PENDING'], true)) {
            return new Resultado(Resultado::APROBADO, Resultado::corto($d['id'] ?? null, 100), monto: $cobro->monto, moneda: $cobro->moneda);
        }

        return new Resultado(Resultado::RECHAZADO, mensaje: 'PayPal no aceptó la devolución', detalle: PaypalOrden::problema($d) ?? 'Devolución rechazada');
    }

    // PayPal firma sus webhooks pero aqui no se verifica la firma: el evento solo avisa
    // y el estado real se confirma con consultar, igual que con Culqi
    public function interpretarWebhook(array $cuerpo): ?EventoWebhook
    {
        $id = $cuerpo['id'] ?? null;
        $tipo = $cuerpo['event_type'] ?? null;

        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $id) || !is_string($tipo) || $tipo === '') {
            return null;
        }

        $recurso = is_array($cuerpo['resource'] ?? null) ? $cuerpo['resource'] : [];
        $captura = str_starts_with($tipo, 'PAYMENT.CAPTURE.');
        $referencia = $captura && is_string($recurso['id'] ?? null) && preg_match(self::ID, $recurso['id']) ? $recurso['id'] : null;

        return new EventoWebhook($id, mb_substr($tipo, 0, 80), $referencia, $referencia !== null);
    }

    // el token de acceso dura horas, se guarda mientras viva esta instancia
    private function acceso(Llaves $llaves): string
    {
        $clave = hash('sha256', $llaves->ambiente . "\0" . ($llaves->publico['client_id'] ?? '') . "\0" . ($llaves->secreto['client_secret'] ?? ''));

        if (($this->accesos[$clave]['vence'] ?? 0) > time()) {
            return $this->accesos[$clave]['token'];
        }

        $basico = base64_encode(($llaves->publico['client_id'] ?? '') . ':' . ($llaves->secreto['client_secret'] ?? ''));
        $r = $this->http->enviar('POST', $this->api($llaves, '/v1/oauth2/token'), ['Authorization' => 'Basic ' . $basico, 'Content-Type' => 'application/x-www-form-urlencoded'], 'grant_type=client_credentials');
        $d = $r->json();

        if (in_array($r->status, [400, 401, 403], true)) {
            throw new ApiError('PayPal no aceptó el Client ID o el Secret');
        }

        if (!$r->exitosa() || !is_string($d['access_token'] ?? null) || $d['access_token'] === '') {
            throw new ApiError('No se pudo conectar con PayPal, intenta de nuevo en un momento', 502);
        }

        $dura = is_int($d['expires_in'] ?? null) ? $d['expires_in'] : 300;
        $this->accesos[$clave] = ['token' => $d['access_token'], 'vence' => time() + max(min($dura, 3600) - 60, 0)];

        return $d['access_token'];
    }

    private function api(Llaves $llaves, string $ruta): string
    {
        $base = $llaves->ambiente === 'produccion'
            ? ($_ENV['PAYPAL_API_PRODUCCION'] ?? 'https://api-m.paypal.com')
            : ($_ENV['PAYPAL_API_PRUEBAS'] ?? 'https://api-m.sandbox.paypal.com');

        return rtrim($base, '/') . $ruta;
    }

    private function script(string $ambiente): string
    {
        return $ambiente === 'produccion'
            ? ($_ENV['PAYPAL_JS_PRODUCCION'] ?? 'https://www.paypal.com/web-sdk/v6/core')
            : ($_ENV['PAYPAL_JS_PRUEBAS'] ?? 'https://www.sandbox.paypal.com/web-sdk/v6/core');
    }

    // el PayPal-Request-Id hace que un reintento devuelva la misma respuesta sin cobrar dos veces
    private function cabeceras(string $acceso, ?string $idPeticion = null): array
    {
        return array_filter([
            'Authorization' => 'Bearer ' . $acceso,
            'Content-Type' => 'application/json',
            'Prefer' => 'return=representation',
            'PayPal-Request-Id' => $idPeticion,
        ]);
    }
}
