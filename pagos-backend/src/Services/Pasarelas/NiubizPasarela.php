<?php

namespace App\Services\Pasarelas;

use App\Support\ApiError;

final class NiubizPasarela implements Pasarela
{
    use RevisaCampos;

    private const MINUTOS_SESION = 15;

    public function __construct(private readonly ClienteHttp $http)
    {
    }

    public function id(): string
    {
        return 'niubiz';
    }

    public function nombre(): string
    {
        return 'Niubiz';
    }

    public function flujo(): string
    {
        return 'retorno';
    }

    public function capacidades(): array
    {
        return ['devolucion' => false, 'webhook' => false, 'minimos' => ['PEN' => 100, 'USD' => 100]];
    }

    public function campos(): array
    {
        return [
            [
                'clave' => 'merchant_id_pen',
                'etiqueta' => 'Código de comercio en soles',
                'secreto' => false,
                'obligatorio' => true,
                'patron' => '^[0-9]{9}$',
                'ayuda' => 'Son 9 dígitos y te lo entregó Niubiz al afiliarte.',
                'ejemplo' => '456879852',
            ],
            [
                'clave' => 'merchant_id_usd',
                'etiqueta' => 'Código de comercio en dólares',
                'secreto' => false,
                'obligatorio' => false,
                'patron' => '^[0-9]{9}$',
                'ayuda' => 'Solo si cobras en dólares. Niubiz da un código distinto por moneda.',
                'ejemplo' => '456879853',
            ],
            [
                'clave' => 'usuario',
                'etiqueta' => 'Usuario de la API',
                'secreto' => false,
                'obligatorio' => true,
                'patron' => '^\S{1,120}$',
                'ayuda' => 'Es el usuario de acceso a la API que te envió Niubiz.',
                'ejemplo' => 'integraciones@tuempresa.pe',
            ],
            [
                'clave' => 'clave',
                'etiqueta' => 'Clave de la API',
                'secreto' => true,
                'obligatorio' => true,
                'patron' => '^.{1,100}$',
                'ayuda' => 'Es la clave de acceso a la API que te envió Niubiz.',
                'ejemplo' => 'tu clave',
            ],
        ];
    }

    public function guia(): array
    {
        return [
            'enlace' => 'https://desarrolladores.niubiz.com.pe/docs/',
            'pasos' => [
                'Pide a Niubiz tu afiliación al Pago Web si aún no la tienes. Te entregan un código de comercio por moneda.',
                'Con el pase a producción Niubiz te envía el usuario y la clave de la API. Para pruebas usa los datos del sandbox publicados en su documentación.',
                'Escribe aquí los códigos de comercio, el usuario y la clave.',
            ],
            'webhook' => ['pasos' => [], 'eventos' => []],
        ];
    }

    public function monedas(array $publico): array
    {
        return array_values(array_filter([
            !empty($publico['merchant_id_pen']) ? 'PEN' : null,
            !empty($publico['merchant_id_usd']) ? 'USD' : null,
        ]));
    }

    public function revisarFormato(array $publico, array $secreto, string $ambiente): void
    {
        $this->revisarCampos($publico, $secreto);
    }

    public function validarCredenciales(Llaves $llaves): void
    {
        $acceso = $this->token($llaves);

        foreach (array_filter([$llaves->publico['merchant_id_pen'] ?? null, $llaves->publico['merchant_id_usd'] ?? null]) as $comercio) {
            $acceso ??= $this->token($llaves);
            $r = $this->http->enviar('POST', $this->url($llaves, "/api.ecommerce/v2/ecommerce/token/session/$comercio"), $this->cabeceras($acceso), json_encode($this->sesion(100, '127.0.0.1', 'validacion@pagos.pe')));
            $acceso = null;

            if ($r->falloRed || $r->status >= 500) {
                throw new ApiError('No se pudo conectar con Niubiz, intenta de nuevo en un momento', 502);
            }

            if (!$r->exitosa()) {
                throw new ApiError('Niubiz no reconoció el código de comercio ' . $comercio);
            }
        }
    }

    public function prepararCheckout(Llaves $llaves, Cobro $cobro): array
    {
        $comercio = $this->comercio($llaves, $cobro->moneda);
        $cuerpo = json_encode($this->sesion($cobro->monto, $cobro->ip, $cobro->correo));
        $r = $this->http->enviar('POST', $this->url($llaves, "/api.ecommerce/v2/ecommerce/token/session/$comercio"), $this->cabeceras($this->token($llaves)), $cuerpo);
        $clave = $r->json()['sessionKey'] ?? null;

        if (!$r->exitosa() || !is_string($clave) || $clave === '') {
            throw new ApiError('No se pudo iniciar el pago con Niubiz, intenta de nuevo', 502);
        }

        return [
            'simulado' => false,
            'script' => $this->script($llaves->ambiente),
            'session_key' => $clave,
            'merchant_id' => $comercio,
            'purchase_number' => (string) $cobro->idIntento,
            'monto' => number_format(self::aDecimal($cobro->monto), 2, '.', ''),
            'moneda' => $cobro->moneda,
            'expiracion_minutos' => self::MINUTOS_SESION,
            'comercio' => rtrim(mb_substr($cobro->comercio, 0, 25)),
            'url_retorno' => $cobro->urlRetorno,
            'url_timeout' => $cobro->urlVolver,
        ];
    }

    public function confirmarCobro(Llaves $llaves, Cobro $cobro, array $datos): Resultado
    {
        $token = $datos['transactionToken'] ?? null;

        if (!is_string($token) || $token === '' || ($datos['channel'] ?? 'web') !== 'web') {
            return new Resultado(Resultado::ERROR, mensaje: 'No llegó el dato de la tarjeta, intenta de nuevo', detalle: 'Falta el transactionToken de Niubiz o el canal no es web');
        }

        $comercio = $this->comercio($llaves, $cobro->moneda);

        try {
            $acceso = $this->token($llaves);
        } catch (ApiError) {
            return new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago, intenta de nuevo', detalle: 'No se obtuvo el acceso de Niubiz');
        }

        $cuerpo = ['channel' => 'web', 'captureType' => 'manual', 'countable' => true, 'order' => [
            'tokenId' => $token,
            'purchaseNumber' => (string) $cobro->idIntento,
            'amount' => self::aDecimal($cobro->monto),
            'currency' => $cobro->moneda,
        ]];
        $r = $this->http->enviar('POST', $this->url($llaves, "/api.authorization/v3/authorization/ecommerce/$comercio"), $this->cabeceras($acceso), json_encode($cuerpo));

        return NiubizAutorizacion::leer($r);
    }

    public function consultar(Llaves $llaves, string $referencia): Resultado
    {
        return new Resultado(Resultado::DESCONOCIDO, $referencia, detalle: 'Niubiz no tiene una consulta de ventas documentada para Pago Web');
    }

    public function devolver(Llaves $llaves, Cobro $cobro, string $referencia, string $motivo): Resultado
    {
        throw new ApiError('Niubiz no permite devolver desde el portal, hazlo en su panel y regístralo como devolución externa');
    }

    public function interpretarWebhook(array $cuerpo): ?EventoWebhook
    {
        return null;
    }

    public static function aDecimal(int $centimos): float
    {
        return round($centimos / 100, 2);
    }

    public static function aCentimos(float|string $monto): int
    {
        return (int) round(((float) $monto) * 100);
    }

    // cada llamada necesita un token de acceso nuevo porque Niubiz lo consume al usarlo
    private function token(Llaves $llaves): string
    {
        $basico = base64_encode(($llaves->publico['usuario'] ?? '') . ':' . ($llaves->secreto['clave'] ?? ''));
        $r = $this->http->enviar('GET', $this->url($llaves, '/api.security/v1/security'), ['Authorization' => 'Basic ' . $basico]);

        if ($r->status === 401) {
            throw new ApiError('Niubiz no aceptó el usuario o la clave');
        }

        if (!$r->exitosa() || trim($r->cuerpo) === '') {
            throw new ApiError('No se pudo conectar con Niubiz, intenta de nuevo en un momento', 502);
        }

        return trim($r->cuerpo);
    }

    private function sesion(int $centimos, string $ip, string $correo): array
    {
        return [
            'channel' => 'web',
            'amount' => self::aDecimal($centimos),
            'antifraud' => ['clientIp' => $ip, 'merchantDefineData' => ['MDD4' => $correo, 'MDD32' => $correo, 'MDD75' => 'Invitado', 'MDD77' => 0]],
        ];
    }

    private function comercio(Llaves $llaves, string $moneda): string
    {
        $comercio = $llaves->publico['merchant_id_' . strtolower($moneda)] ?? '';

        if ($comercio === '') {
            throw new ApiError("Niubiz no tiene un código de comercio para $moneda", 422);
        }

        return $comercio;
    }

    private function url(Llaves $llaves, string $ruta): string
    {
        $base = $llaves->ambiente === 'produccion'
            ? ($_ENV['NIUBIZ_URL_PRODUCCION'] ?? 'https://apiprod.vnforapps.com')
            : ($_ENV['NIUBIZ_URL_PRUEBAS'] ?? 'https://apisandbox.vnforappstest.com');

        return rtrim($base, '/') . $ruta;
    }

    private function script(string $ambiente): string
    {
        return $ambiente === 'produccion'
            ? ($_ENV['NIUBIZ_JS_PRODUCCION'] ?? 'https://static-content.vnforapps.com/v2/js/checkout.js')
            : ($_ENV['NIUBIZ_JS_PRUEBAS'] ?? 'https://static-content-qas.vnforapps.com/env/sandbox/js/checkout.js');
    }

    private function cabeceras(string $token): array
    {
        return ['Authorization' => $token, 'Content-Type' => 'application/json'];
    }
}
