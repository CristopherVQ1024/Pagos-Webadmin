<?php

use App\Services\Pasarelas\Catalogo;
use App\Services\Pasarelas\ClienteHttp;
use App\Services\Pasarelas\Cobro;
use App\Services\Pasarelas\CulqiPasarela;
use App\Services\Pasarelas\Llaves;
use App\Services\Pasarelas\NiubizPasarela;
use App\Services\Pasarelas\PasarelaSimulada;
use App\Services\Pasarelas\RespuestaHttp;
use App\Services\Pasarelas\Resultado;

class ClienteHttpFalso extends ClienteHttp
{
    public array $cola = [];
    public array $peticiones = [];

    public function __construct()
    {
    }

    public function enviar(string $metodo, string $url, array $cabeceras = [], ?string $cuerpo = null): RespuestaHttp
    {
        $this->peticiones[] = ['metodo' => $metodo, 'url' => $url, 'cabeceras' => $cabeceras, 'cuerpo' => $cuerpo, 'json' => json_decode((string) $cuerpo, true)];

        return array_shift($this->cola) ?? new RespuestaHttp(0, '', true);
    }

    public function encolar(int $status, array|string $cuerpo = []): static
    {
        $this->cola[] = new RespuestaHttp($status, is_array($cuerpo) ? json_encode($cuerpo) : $cuerpo);

        return $this;
    }

    public function sinRed(): static
    {
        $this->cola[] = new RespuestaHttp(0, '', true);

        return $this;
    }
}

function cobroPrueba(array $cambios = []): Cobro
{
    $c = $cambios + ['idIntento' => 124, 'idPago' => 15, 'codigoPago' => str_repeat('a', 24), 'monto' => 15050, 'moneda' => 'PEN', 'concepto' => 'Pedido 1001', 'correo' => 'ana@correo.com', 'ip' => '10.0.0.1', 'comercio' => 'Bodega Ana', 'ambiente' => 'pruebas', 'urlRetorno' => 'http://api.test/publico/pagos/x/intentos/124/retorno', 'urlVolver' => 'http://app.test/pagar/bodega-ana/x?intento=124'];

    return new Cobro(...$c);
}

function resultadoEs(Resultado $r, string $estado): bool
{
    return $r->estado === $estado;
}

$_ENV['CULQI_API_URL'] = 'http://culqi.test/v2';
$_ENV['NIUBIZ_URL_PRUEBAS'] = 'http://niubiz-pruebas.test';
$_ENV['NIUBIZ_URL_PRODUCCION'] = 'http://niubiz-prod.test';
$_ENV['PAYPAL_API_PRUEBAS'] = 'http://paypal-pruebas.test';
$_ENV['PAYPAL_API_PRODUCCION'] = 'http://paypal-prod.test';
$_ENV['PAGOS_MODO'] = 'simulado';

echo "\nllaves y catalogo\n";
$secretoPrueba = 'sk_test_abcdef123456';
$llaves = new Llaves(1, 7, 'culqi', 'pruebas', ['llave_publica' => 'pk_test_abcdef123456'], ['llave_secreta' => $secretoPrueba]);
ob_start();
var_dump($llaves);
print_r($llaves);
$volcado = ob_get_clean();
check('llaves no muestra el secreto al volcar', !str_contains($volcado, $secretoPrueba) && str_contains($volcado, 'pk_test_abcdef123456'));
check('catalogo en modo simulado envuelve la pasarela', Catalogo::obtener('culqi') instanceof PasarelaSimulada);
$_ENV['PAGOS_MODO'] = 'real';
check('catalogo en modo real entrega la pasarela real', Catalogo::obtener('culqi') instanceof CulqiPasarela && Catalogo::obtener('niubiz') instanceof NiubizPasarela);
check('catalogo lista las pasarelas', array_keys(Catalogo::todas()) === ['culqi', 'niubiz', 'paypal']);
check('pasarela desconocida da 404', lanza(fn() => Catalogo::obtener('mercadopago'), App\Support\ApiError::class));
check('modo invalido cae en simulado', ($_ENV['PAGOS_MODO'] = 'otro') && Catalogo::modo() === 'simulado');
$_ENV['PAGOS_MODO'] = 'simulado';

echo "\nniubiz conversion de montos\n";
check('15050 centimos son 150.5', NiubizPasarela::aDecimal(15050) === 150.5);
check('150.5 viaja como 150.5 en el json', json_encode(['amount' => NiubizPasarela::aDecimal(15050)]) === '{"amount":150.5}');
check('1 centimo no deja residuos', json_encode(NiubizPasarela::aDecimal(1)) === '0.01' && json_encode(NiubizPasarela::aDecimal(1999)) === '19.99');
check('aCentimos de 150.5 y 150.50', NiubizPasarela::aCentimos(150.5) === 15050 && NiubizPasarela::aCentimos('150.50') === 15050);
check('aCentimos no pierde un centimo por flotantes', NiubizPasarela::aCentimos(19.99) === 1999 && NiubizPasarela::aCentimos('1.15') === 115 && NiubizPasarela::aCentimos(0.29) === 29);

echo "\nsimulada\n";
$clienteSim = new ClienteHttpFalso();
$sim = new PasarelaSimulada(new CulqiPasarela($clienteSim));
$llavesSim = fn(string $secreto) => new Llaves(1, 7, 'culqi', 'pruebas', [], ['llave_secreta' => $secreto]);
check('simulada toma los datos de la real', $sim->id() === 'culqi' && $sim->nombre() === 'Culqi' && $sim->flujo() === 'token' && $sim->campos() === (new CulqiPasarela($clienteSim))->campos() && $sim->capacidades()['devolucion'] === true);
check('simulada valida sin red', !lanza(fn() => $sim->validarCredenciales($llavesSim('sk_test_normal'))) && $clienteSim->peticiones === []);
check('simulada rechaza llaves con rechazar', lanza(fn() => $sim->validarCredenciales($llavesSim('sk_test_rechazar')), App\Support\ApiError::class));
try {
    $sim->validarCredenciales($llavesSim('sk_test_caida'));
} catch (App\Support\ApiError $e) {
    check('simulada cae con 502', $e->status === 502);
}
$checkout = $sim->prepararCheckout($llaves, cobroPrueba());
check('checkout simulado', $checkout === ['simulado' => true, 'pasarela' => 'culqi', 'flujo' => 'token', 'monto' => 15050, 'moneda' => 'PEN', 'url_retorno' => cobroPrueba()->urlRetorno]);
try {
    $sim->prepararCheckout($llaves, cobroPrueba(['ambiente' => 'produccion']));
} catch (App\Support\ApiError $e) {
    check('simulada no cobra en produccion', $e->status === 409);
}
$r = $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'sim_aprobar']);
check('sim_aprobar', $r->estado === 'aprobado' && $r->referencia === 'sim_124' && $r->autorizacion === '000000' && $r->monto === 15050 && $r->moneda === 'PEN' && isset($r->resumen['tarjeta']), $r);
$r = $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'sim_rechazar']);
check('sim_rechazar', $r->estado === 'rechazado' && $r->mensaje === 'Tarjeta rechazada (simulado)', $r);
check('sim_3ds pide accion', ($r = $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'sim_3ds']))->estado === 'requiere_accion' && $r->accion === ['tipo' => '3ds_simulado']);
check('sim_3ds con autenticacion aprueba', $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'sim_3ds', 'autenticacion' => ['simulada' => true]])->estado === 'aprobado');
check('sim_error', $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'sim_error'])->estado === 'error');
check('sim_sin_respuesta', $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'sim_sin_respuesta'])->estado === 'desconocido');
check('token desconocido o sin token rechaza', $sim->confirmarCobro($llaves, cobroPrueba(), ['token' => 'otro'])->estado === 'rechazado' && $sim->confirmarCobro($llaves, cobroPrueba(), [])->estado === 'rechazado');
check('confirmar en produccion no cobra', lanza(fn() => $sim->confirmarCobro($llaves, cobroPrueba(['ambiente' => 'produccion']), ['token' => 'sim_aprobar']), App\Support\ApiError::class));
$r = $sim->consultar($llaves, 'sim_124');
check('consultar sim_n', $r->estado === 'aprobado' && $r->idIntento === 124 && $sim->consultar($llaves, 'chr_test_x')->estado === 'error');
$r = $sim->devolver($llaves, cobroPrueba(), 'sim_124', 'motivo');
check('devolver simulado', $r->estado === 'aprobado' && $r->referencia === 'sim_dev_124');

echo "\ncliente http\n";
$log = sys_get_temp_dir() . '/pagos-unidad-' . bin2hex(random_bytes(4)) . '.log';
$anterior = ini_set('error_log', $log);
$real = new ClienteHttp();
$r = $real->enviar('GET', 'http://127.0.0.1:1/ruta/privada?token=sk_test_secretoenurl123', ['Authorization' => 'Bearer sk_test_secretoenheader123']);
ini_set('error_log', $anterior);
$registro = (string) @file_get_contents($log);
@unlink($log);
check('cliente marca la falla de red sin lanzar', $r->falloRed && $r->status === 0 && !$r->exitosa());
check('el log lleva host y ruta sin query ni cabeceras', str_contains($registro, 'pasarela 127.0.0.1/ruta/privada') && !str_contains($registro, 'token=') && !str_contains($registro, 'sk_test_'), $registro);
check('respuesta http lee json y descarta basura', (new RespuestaHttp(200, '{"a":1}'))->json() === ['a' => 1] && (new RespuestaHttp(200, 'basura'))->json() === [] && (new RespuestaHttp(204, ''))->exitosa() && !(new RespuestaHttp(500, ''))->exitosa());
check('resumen descarta una tarjeta sin enmascarar', Resultado::resumen('4111111111111111', 'Visa', '000') === ['marca' => 'Visa', 'codigo' => '000'] && Resultado::resumen('411111******1111', null, null) === ['tarjeta' => '411111******1111']);
