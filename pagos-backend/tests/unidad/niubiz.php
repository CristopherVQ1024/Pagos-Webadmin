<?php

use App\Services\Pasarelas\Llaves;
use App\Services\Pasarelas\NiubizPasarela;
use App\Support\ApiError;

$nuevoNiubiz = function () {
    $http = new ClienteHttpFalso();

    return [new NiubizPasarela($http), $http];
};
$publicoNiubiz = ['merchant_id_pen' => '456879852', 'merchant_id_usd' => '456879853', 'usuario' => 'user@bueno.com'];
$llavesNiubiz = fn(string $ambiente = 'pruebas', ?array $publico = null) => new Llaves(2, 7, 'niubiz', $ambiente, $publico ?? $publicoNiubiz, ['clave' => 'clave-buena']);
$autorizado = fn(array $mapa = [], array $orden = []) => [
    'header' => ['ecoreTransactionUUID' => 'u-1'],
    'order' => $orden + ['purchaseNumber' => '124', 'amount' => 150.5, 'currency' => 'PEN', 'authorizedAmount' => 150.5, 'authorizationCode' => '173424', 'actionCode' => '000', 'transactionId' => '0993202840246052'],
    'dataMap' => $mapa + ['STATUS' => 'Authorized', 'ACTION_CODE' => '000', 'ACTION_DESCRIPTION' => 'Aprobado y completado con exito', 'CARD' => '455170******8329', 'BRAND' => 'visa', 'TRANSACTION_ID' => '0993202840246052', 'AUTHORIZATION_CODE' => '173424', 'AMOUNT' => '150.50'],
];
$denegado = ['errorCode' => 400, 'errorMessage' => 'Not Authorized', 'data' => ['ACTION_CODE' => '129', 'ACTION_DESCRIPTION' => 'Tarjeta no operativa', 'STATUS' => 'Not Authorized', 'CARD' => '491914******9067', 'BRAND' => 'visa', 'TRANSACTION_ID' => '996220966728764']];
$cobrar = function (callable $preparar, array $datos = ['transactionToken' => 'tt-aprobado'], ?array $cobro = null) use ($nuevoNiubiz, $llavesNiubiz) {
    [$p, $http] = $nuevoNiubiz();
    $preparar($http);

    return [$p->confirmarCobro($llavesNiubiz(), cobroPrueba($cobro ?? []), $datos), $http];
};

echo "\nniubiz formato y validacion\n";
[$niubiz, $http] = $nuevoNiubiz();
check('niubiz acepta el formato', !lanza(fn() => $niubiz->revisarFormato($publicoNiubiz, ['clave' => 'clave-buena'], 'pruebas'), ApiError::class));
check('el comercio en dolares es opcional', !lanza(fn() => $niubiz->revisarFormato(['merchant_id_pen' => '456879852', 'usuario' => 'u@x.com'], ['clave' => 'c'], 'produccion'), ApiError::class));
foreach (['comercio de 8 digitos' => [['merchant_id_pen' => '45687985'] + $publicoNiubiz, ['clave' => 'c']], 'comercio con letras' => [['merchant_id_usd' => '45687985a'] + $publicoNiubiz, ['clave' => 'c']], 'sin comercio en soles' => [['usuario' => 'u@x.com'], ['clave' => 'c']], 'sin usuario' => [['merchant_id_pen' => '456879852'], ['clave' => 'c']], 'usuario con espacios' => [['usuario' => 'a b'] + $publicoNiubiz, ['clave' => 'c']], 'sin clave' => [$publicoNiubiz, []], 'clave en arreglo' => [$publicoNiubiz, ['clave' => ['x']]]] as $nombre => $args) {
    check("niubiz rechaza $nombre", lanza(fn() => $niubiz->revisarFormato($args[0], $args[1], 'pruebas'), ApiError::class));
}
check('niubiz capacidades y monedas', $niubiz->capacidades() === ['devolucion' => false, 'webhook' => false, 'minimos' => ['PEN' => 100, 'USD' => 100]] && $niubiz->flujo() === 'retorno' && $niubiz->monedas($publicoNiubiz) === ['PEN', 'USD'] && $niubiz->monedas(['merchant_id_pen' => '456879852']) === ['PEN'] && $niubiz->monedas([]) === []);
check('niubiz campos', array_column($niubiz->campos(), 'secreto', 'clave') === ['merchant_id_pen' => false, 'merchant_id_usd' => false, 'usuario' => false, 'clave' => true]);

$http->encolar(201, 'eyJ.token1.firma')->encolar(200, ['sessionKey' => 's1', 'expirationTime' => 1])->encolar(201, 'eyJ.token2.firma')->encolar(200, ['sessionKey' => 's2', 'expirationTime' => 1]);
check('validar con dos comercios', !lanza(fn() => $niubiz->validarCredenciales($llavesNiubiz()), ApiError::class) && count($http->peticiones) === 4);
check('validar pide token y una sesion de 1.00 por comercio', $http->peticiones[0]['url'] === 'http://niubiz-pruebas.test/api.security/v1/security' && $http->peticiones[0]['cabeceras']['Authorization'] === 'Basic ' . base64_encode('user@bueno.com:clave-buena') && $http->peticiones[1]['url'] === 'http://niubiz-pruebas.test/api.ecommerce/v2/ecommerce/token/session/456879852' && $http->peticiones[1]['cabeceras']['Authorization'] === 'eyJ.token1.firma' && (float) $http->peticiones[1]['json']['amount'] === 1.0 && $http->peticiones[3]['url'] === 'http://niubiz-pruebas.test/api.ecommerce/v2/ecommerce/token/session/456879853' && $http->peticiones[3]['cabeceras']['Authorization'] === 'eyJ.token2.firma');
[$niubiz, $http] = $nuevoNiubiz();
$http->encolar(201, 'tok')->encolar(200, ['sessionKey' => 's1']);
$niubiz->validarCredenciales($llavesNiubiz('produccion', ['merchant_id_pen' => '456879852', 'usuario' => 'u']));
check('sin dolares valida un solo comercio y usa el host de produccion', count($http->peticiones) === 2 && str_starts_with($http->peticiones[0]['url'], 'http://niubiz-prod.test/'));
$caso = function (string $nombre, callable $preparar, int $status) use ($nuevoNiubiz, $llavesNiubiz) {
    [$p, $h] = $nuevoNiubiz();
    $preparar($h);
    try {
        $p->validarCredenciales($llavesNiubiz());
        check($nombre, false);
    } catch (ApiError $e) {
        check("$nombre da $status", $e->status === $status && !str_contains($e->getMessage(), 'clave-buena'), $e->getMessage());
    }
};
$caso('validar con usuario malo', fn($h) => $h->encolar(401, 'Unauthorized access'), 422);
$caso('validar con la seguridad caida', fn($h) => $h->encolar(500, ''), 502);
$caso('validar sin red', fn($h) => $h->sinRed(), 502);
$caso('validar con comercio que no existe', fn($h) => $h->encolar(201, 'tok')->encolar(400, ['errorCode' => 400, 'errorMessage' => 'Merchant 123456789 not found.']), 422);
$caso('validar con la sesion caida', fn($h) => $h->encolar(201, 'tok')->encolar(500, ''), 502);
$caso('validar sin red en la sesion', fn($h) => $h->encolar(201, 'tok')->sinRed(), 502);

echo "\nniubiz checkout\n";
[$niubiz, $http] = $nuevoNiubiz();
$http->encolar(201, 'eyJ.acceso.firma')->encolar(200, ['sessionKey' => 'abc123', 'expirationTime' => 1796399890479]);
$checkout = $niubiz->prepararCheckout($llavesNiubiz(), cobroPrueba(['comercio' => 'Una bodega con un nombre larguisimo']));
$sesion = $http->peticiones[1];
check('checkout de niubiz con los datos del contrato', $checkout === ['simulado' => false, 'script' => 'https://static-content-qas.vnforapps.com/env/sandbox/js/checkout.js', 'session_key' => 'abc123', 'merchant_id' => '456879852', 'purchase_number' => '124', 'monto' => '150.50', 'moneda' => 'PEN', 'expiracion_minutos' => 15, 'comercio' => 'Una bodega con un nombre', 'url_retorno' => cobroPrueba()->urlRetorno, 'url_timeout' => cobroPrueba()->urlVolver], $checkout);
check('la sesion lleva monto decimal sin comillas y el token sin Bearer', str_contains((string) $sesion['cuerpo'], '"amount":150.5,') && $sesion['cabeceras']['Authorization'] === 'eyJ.acceso.firma' && $sesion['json']['channel'] === 'web' && $sesion['json']['antifraud']['clientIp'] === '10.0.0.1' && $sesion['json']['antifraud']['merchantDefineData'] === ['MDD4' => 'ana@correo.com', 'MDD32' => 'ana@correo.com', 'MDD75' => 'Invitado', 'MDD77' => 0], $sesion['cuerpo']);
$http->encolar(201, 'tok')->encolar(200, ['sessionKey' => 'usd1']);
$checkout = $niubiz->prepararCheckout($llavesNiubiz(), cobroPrueba(['moneda' => 'USD', 'monto' => 2500]));
check('en dolares usa su comercio y monto', $checkout['merchant_id'] === '456879853' && $checkout['monto'] === '25.00' && str_ends_with($http->peticiones[3]['url'], '/token/session/456879853'));
$http->encolar(201, 'tok')->encolar(200, ['sessionKey' => 'prod1']);
$checkout = $niubiz->prepararCheckout($llavesNiubiz('produccion'), cobroPrueba());
check('en produccion usa el script de produccion', $checkout['script'] === 'https://static-content.vnforapps.com/v2/js/checkout.js');
$sinUsd = $llavesNiubiz('pruebas', ['merchant_id_pen' => '456879852', 'usuario' => 'u']);
$antes = count($http->peticiones);
try {
    $niubiz->prepararCheckout($sinUsd, cobroPrueba(['moneda' => 'USD']));
} catch (ApiError $e) {
    check('moneda sin comercio da 422 sin llamar', $e->status === 422 && count($http->peticiones) === $antes);
}
foreach (['sesion 400' => [fn($h) => $h->encolar(201, 'tok')->encolar(400, ['errorMessage' => 'amount is not valid.'])], 'sesion sin clave' => [fn($h) => $h->encolar(201, 'tok')->encolar(200, [])], 'seguridad 401' => [fn($h) => $h->encolar(401, 'Unauthorized')], 'sin red' => [fn($h) => $h->sinRed()]] as $nombre => [$preparar]) {
    [$p, $h] = $nuevoNiubiz();
    $preparar($h);
    check("checkout con $nombre lanza ApiError", lanza(fn() => $p->prepararCheckout($llavesNiubiz(), cobroPrueba()), ApiError::class));
}

echo "\nniubiz cobros\n";
[$r, $h] = $cobrar(fn($h) => $h->encolar(201, 'tok-acceso')->encolar(200, $autorizado()));
$p = $h->peticiones[1];
check('autorizacion aprobada', $r->estado === 'aprobado' && $r->referencia === '0993202840246052' && $r->autorizacion === '173424' && $r->monto === 15050 && $r->moneda === 'PEN' && $r->resumen === ['tarjeta' => '455170******8329', 'marca' => 'visa', 'codigo' => '000'], $r);
check('la autorizacion se envia como documenta niubiz', $p['url'] === 'http://niubiz-pruebas.test/api.authorization/v3/authorization/ecommerce/456879852' && $p['cabeceras']['Authorization'] === 'tok-acceso' && $p['json'] === ['channel' => 'web', 'captureType' => 'manual', 'countable' => true, 'order' => ['tokenId' => 'tt-aprobado', 'purchaseNumber' => '124', 'amount' => 150.5, 'currency' => 'PEN']], $p['cuerpo']);
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(200, $autorizado(['ACTION_CODE' => '010'])));
check('el codigo 010 tambien aprueba', $r->estado === 'aprobado');
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(200, $autorizado(['STATUS' => 'Not Authorized', 'ACTION_CODE' => '000'])));
check('estado distinto de Authorized no aprueba', $r->estado === 'rechazado');
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(200, $autorizado(['ACTION_CODE' => '129'])));
check('codigo distinto de 000 y 010 no aprueba', $r->estado === 'rechazado');
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(400, $denegado));
check('rechazo con datos del banco', $r->estado === 'rechazado' && $r->referencia === '996220966728764' && $r->mensaje === 'El banco rechazó el pago, prueba con otra tarjeta' && $r->detalle === 'Código 129: Tarjeta no operativa' && $r->resumen['codigo'] === '129', $r);
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(400, ['errorCode' => 400, 'errorMessage' => 'Token id does not exist', 'data' => ['AMOUNT' => '150.5']]));
check('token inexistente es error y no cobro', $r->estado === 'error' && $r->detalle === 'Token id does not exist', $r);
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(401, 'Unauthorized Access'));
check('401 es error', $r->estado === 'error');
foreach (['504' => [504, ''], '500' => [500, 'x'], '406 idempotencia' => [406, 'Too many request with same payload [Idempotent policy]'], '200 malformado' => [200, 'no es json'], '200 vacio' => [200, []]] as $nombre => [$status, $cuerpo]) {
    [$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar($status, $cuerpo));
    check("respuesta $nombre es desconocida", $r->estado === 'desconocido', $r);
}
[$r] = $cobrar(fn($h) => $h->encolar(201, 'tok')->sinRed());
check('falla de red al autorizar es desconocido', $r->estado === 'desconocido');
[$r, $h] = $cobrar(fn($h) => $h->sinRed());
check('falla de red al pedir el acceso es error y no autoriza', $r->estado === 'error' && count($h->peticiones) === 1);
[$r, $h] = $cobrar(fn($h) => $h, []);
check('sin transactionToken es error y no llama', $r->estado === 'error' && $h->peticiones === []);
[$r, $h] = $cobrar(fn($h) => $h, ['transactionToken' => 'cip123', 'channel' => 'pagoefectivo']);
check('un canal distinto de web no se autoriza', $r->estado === 'error' && $h->peticiones === []);
[$r, $h] = $cobrar(fn($h) => $h->encolar(201, 'tok')->encolar(200, $autorizado(orden: ['currency' => 'USD'])), ['transactionToken' => 'tt-aprobado'], ['moneda' => 'USD', 'monto' => 2500]);
check('en dolares autoriza con su comercio', str_ends_with($h->peticiones[1]['url'], '/ecommerce/456879853') && $h->peticiones[1]['json']['order']['currency'] === 'USD' && (float) $h->peticiones[1]['json']['order']['amount'] === 25.0 && $r->moneda === 'USD');

[$niubiz, $http] = $nuevoNiubiz();
check('niubiz consultar es desconocido', $niubiz->consultar($llavesNiubiz(), '0993202840246052')->estado === 'desconocido' && $http->peticiones === []);
check('niubiz no devuelve por api', lanza(fn() => $niubiz->devolver($llavesNiubiz(), cobroPrueba(), '0993202840246052', 'm'), ApiError::class));
check('niubiz no tiene webhook', $niubiz->interpretarWebhook(['id' => 'x', 'type' => 'y']) === null);
