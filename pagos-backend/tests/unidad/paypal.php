<?php

use App\Services\Pasarelas\Llaves;
use App\Services\Pasarelas\PaypalOrden;
use App\Services\Pasarelas\PaypalPasarela;
use App\Support\ApiError;

$idPaypal = 'AcVb3abcdefghijklmnopqrstuvwxyz0123456789';
$secretoPaypal = 'EKx9abcdefghijklmnopqrstuvwxyz0123456789';
$llavesPaypal = fn(string $ambiente = 'pruebas') => new Llaves(3, 7, 'paypal', $ambiente, ['client_id' => $idPaypal], ['client_secret' => $secretoPaypal]);
$cobroUsd = fn(array $cambios = []) => cobroPrueba($cambios + ['moneda' => 'USD']);
$acceso = ['access_token' => 'A21AAtokendeprueba', 'token_type' => 'Bearer', 'expires_in' => 32400];
$captura = fn(array $cambios = []) => array_replace_recursive(['id' => '3C679366HH908993F', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '150.50'], 'custom_id' => '124', 'final_capture' => true], $cambios);
$orden = fn(string $estado, ?array $cap = null, string $custom = '124') => [
    'id' => '5O190127TN364715T',
    'status' => $estado,
    'purchase_units' => [array_filter(['reference_id' => str_repeat('a', 24), 'custom_id' => $custom, 'amount' => ['currency_code' => 'USD', 'value' => '150.50'], 'payments' => $cap === null ? null : ['captures' => [$cap]]])],
];
$nuevoPaypal = function () use ($acceso) {
    $http = new ClienteHttpFalso();
    $http->encolar(200, $acceso);

    return [new PaypalPasarela($http), $http];
};

echo "\npaypal montos\n";
check('aTexto da dos decimales sin flotantes', PaypalOrden::aTexto(15050) === '150.50' && PaypalOrden::aTexto(1) === '0.01' && PaypalOrden::aTexto(100) === '1.00' && PaypalOrden::aTexto(1999) === '19.99');
check('aCentimos lee el texto de PayPal', PaypalOrden::aCentimos('150.50') === 15050 && PaypalOrden::aCentimos('150.5') === 15050 && PaypalOrden::aCentimos('100') === 10000 && PaypalOrden::aCentimos('1.15') === 115);
check('aCentimos descarta lo que no es monto', PaypalOrden::aCentimos('1.155') === null && PaypalOrden::aCentimos('-1.00') === null && PaypalOrden::aCentimos(150.5) === null && PaypalOrden::aCentimos('1e3') === null && PaypalOrden::aCentimos(null) === null);

echo "\npaypal formato y llaves\n";
[$paypal, $http] = $nuevoPaypal();
check('paypal capacidades, monedas y flujo', $paypal->capacidades() === ['devolucion' => true, 'webhook' => true, 'minimos' => ['USD' => 100]] && $paypal->monedas([]) === ['USD'] && $paypal->flujo() === 'token' && $paypal->id() === 'paypal');
check('paypal campos completos', array_keys($paypal->campos()[0]) === ['clave', 'etiqueta', 'secreto', 'obligatorio', 'patron', 'ayuda', 'ejemplo'] && array_column($paypal->campos(), 'secreto', 'clave') === ['client_id' => false, 'client_secret' => true]);
check('paypal acepta llaves con formato', !lanza(fn() => $paypal->revisarFormato(['client_id' => $idPaypal], ['client_secret' => $secretoPaypal], 'pruebas'), ApiError::class));
foreach (['sin secret' => [['client_id' => $idPaypal], []], 'sin client id' => [[], ['client_secret' => $secretoPaypal]], 'muy corto' => [['client_id' => 'abc'], ['client_secret' => $secretoPaypal]], 'con espacios' => [['client_id' => "$idPaypal x"], ['client_secret' => $secretoPaypal]]] as $nombre => [$publico, $secreto]) {
    check("paypal rechaza $nombre", lanza(fn() => $paypal->revisarFormato($publico, $secreto, 'pruebas'), ApiError::class));
}

check('validar con token es valida', !lanza(fn() => $paypal->validarCredenciales($llavesPaypal()), ApiError::class));
$p = $http->peticiones[0];
check('validar pide el token con Basic a sandbox', $p['metodo'] === 'POST' && $p['url'] === 'http://paypal-pruebas.test/v1/oauth2/token' && $p['cabeceras']['Authorization'] === 'Basic ' . base64_encode("$idPaypal:$secretoPaypal") && $p['cuerpo'] === 'grant_type=client_credentials', $p);
check('el token se reutiliza en la misma instancia', !lanza(fn() => $paypal->validarCredenciales($llavesPaypal())) && count($http->peticiones) === 1);
foreach ([401 => 422, 400 => 422, 500 => 502, 429 => 502] as $status => $esperado) {
    $h = (new ClienteHttpFalso())->encolar($status, ['error' => 'invalid_client']);
    try {
        (new PaypalPasarela($h))->validarCredenciales($llavesPaypal());
        check("validar con $status lanza", false);
    } catch (ApiError $e) {
        check("validar con $status da {$e->status}", $e->status === $esperado && !str_contains($e->getMessage(), $secretoPaypal));
    }
}
$h = (new ClienteHttpFalso())->encolar(200, ['token_type' => 'Bearer']);
check('token sin access_token da 502', lanza(fn() => (new PaypalPasarela($h))->validarCredenciales($llavesPaypal()), ApiError::class));
$h = (new ClienteHttpFalso())->sinRed();
try {
    (new PaypalPasarela($h))->validarCredenciales($llavesPaypal());
} catch (ApiError $e) {
    check('validar sin red da 502', $e->status === 502);
}
$h = (new ClienteHttpFalso())->encolar(200, $acceso);
(new PaypalPasarela($h))->validarCredenciales($llavesPaypal('produccion'));
check('produccion usa la api live', $h->peticiones[0]['url'] === 'http://paypal-prod.test/v1/oauth2/token');

echo "\npaypal checkout\n";
[$paypal, $http] = $nuevoPaypal();
$http->encolar(200, ['id' => '5O190127TN364715T', 'status' => 'PAYER_ACTION_REQUIRED']);
$checkout = $paypal->prepararCheckout($llavesPaypal(), $cobroUsd());
$p = $http->peticiones[1];
check('checkout trae la orden y el sdk v6 de sandbox', $checkout === ['simulado' => false, 'script' => 'https://www.sandbox.paypal.com/web-sdk/v6/core', 'client_id' => $idPaypal, 'order_id' => '5O190127TN364715T', 'monto' => 15050, 'moneda' => 'USD'], $checkout);
check('la orden se crea con el monto de la base', $p['url'] === 'http://paypal-pruebas.test/v2/checkout/orders' && $p['json']['intent'] === 'CAPTURE' && $p['json']['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => '150.50'], $p['json']);
check('la orden lleva el intento y es idempotente', $p['json']['purchase_units'][0]['custom_id'] === '124' && $p['json']['purchase_units'][0]['invoice_id'] === str_repeat('a', 24) . '-124' && $p['cabeceras']['PayPal-Request-Id'] === 'orden-' . str_repeat('a', 24) . '-124' && $p['cabeceras']['Authorization'] === 'Bearer A21AAtokendeprueba');
check('la orden vuelve al retorno y no pide envio', $p['json']['payment_source']['paypal']['experience_context']['return_url'] === cobroPrueba()->urlRetorno && $p['json']['payment_source']['paypal']['experience_context']['cancel_url'] === cobroPrueba()->urlVolver && $p['json']['payment_source']['paypal']['experience_context']['shipping_preference'] === 'NO_SHIPPING');
[$paypal, $http] = $nuevoPaypal();
$http->encolar(200, ['id' => 'x', 'status' => 'CREATED']);
check('checkout con un id raro da 502', lanza(fn() => $paypal->prepararCheckout($llavesPaypal(), $cobroUsd()), ApiError::class));
[$paypal, $http] = $nuevoPaypal();
$http->encolar(422, ['name' => 'UNPROCESSABLE_ENTITY']);
try {
    $paypal->prepararCheckout($llavesPaypal(), $cobroUsd());
} catch (ApiError $e) {
    check('checkout rechazado por PayPal da 502', $e->status === 502);
}
[$paypal, $http] = $nuevoPaypal();
check('checkout en soles no llama a PayPal', lanza(fn() => $paypal->prepararCheckout($llavesPaypal(), cobroPrueba()), ApiError::class) && $http->peticiones === []);

echo "\npaypal cobros\n";
$confirmar = function (array $respuestas, array $datos = ['token' => '5O190127TN364715T']) use ($nuevoPaypal, $llavesPaypal, $cobroUsd) {
    [$paypal, $http] = $nuevoPaypal();

    foreach ($respuestas as [$status, $cuerpo]) {
        $status === 0 ? $http->sinRed() : $http->encolar($status, $cuerpo);
    }

    return [$paypal->confirmarCobro($llavesPaypal(), $cobroUsd(), $datos), $http];
};
[$r, $http] = $confirmar([[200, $orden('APPROVED')], [201, $orden('COMPLETED', $captura())]]);
check('captura aprobada', $r->estado === 'aprobado' && $r->referencia === '3C679366HH908993F' && $r->monto === 15050 && $r->moneda === 'USD' && $r->idIntento === 124 && $r->resumen === ['marca' => 'PayPal', 'codigo' => 'COMPLETED'], $r);
check('revisa la orden y luego captura con idempotencia', $http->peticiones[1]['metodo'] === 'GET' && $http->peticiones[1]['url'] === 'http://paypal-pruebas.test/v2/checkout/orders/5O190127TN364715T' && $http->peticiones[2]['url'] === 'http://paypal-pruebas.test/v2/checkout/orders/5O190127TN364715T/capture' && $http->peticiones[2]['cabeceras']['PayPal-Request-Id'] === 'captura-' . str_repeat('a', 24) . '-124' && $http->peticiones[2]['cabeceras']['Prefer'] === 'return=representation');
[$r, $http] = $confirmar([[200, $orden('APPROVED', null, '999')]]);
check('una orden de otro intento no se captura', $r->estado === 'error' && count($http->peticiones) === 2, $r);
[$r, $http] = $confirmar([[404, ['name' => 'RESOURCE_NOT_FOUND']]]);
check('una orden ajena no se captura', $r->estado === 'error' && count($http->peticiones) === 2, $r);
[$r, $http] = $confirmar([[200, $orden('CREATED')]]);
check('una orden sin aprobar no se captura', $r->estado === 'error' && count($http->peticiones) === 2, $r);
[$r, $http] = $confirmar([[200, $orden('COMPLETED', $captura())]]);
check('una orden ya capturada se lee sin capturar de nuevo', $r->estado === 'aprobado' && $r->referencia === '3C679366HH908993F' && count($http->peticiones) === 2, $r);
[$r, $http] = $confirmar([[0, null]]);
check('sin red al revisar la orden es error y no captura', $r->estado === 'error' && count($http->peticiones) === 2, $r);
[$r, $http] = $confirmar([[200, $orden('APPROVED')], [0, null]]);
check('sin red al capturar es desconocido', $r->estado === 'desconocido', $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [503, ['name' => 'SERVICE_UNAVAILABLE']]]);
check('503 al capturar es desconocido', $r->estado === 'desconocido', $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [422, ['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'INSTRUMENT_DECLINED']]]]]);
check('medio de pago rechazado', $r->estado === 'rechazado' && $r->detalle === 'INSTRUMENT_DECLINED' && $r->resumen['codigo'] === 'INSTRUMENT_DECLINED', $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [422, ['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'ORDER_ALREADY_CAPTURED']]]]]);
check('orden ya capturada al capturar queda para revisar', $r->estado === 'desconocido', $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [201, $orden('COMPLETED', $captura(['status' => 'PENDING', 'status_details' => ['reason' => 'PENDING_REVIEW']]))]]);
check('captura pendiente es desconocido con el motivo', $r->estado === 'desconocido' && str_contains((string) $r->detalle, 'PENDING_REVIEW') && $r->referencia === '3C679366HH908993F', $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [201, $orden('COMPLETED', $captura(['status' => 'DECLINED']))]]);
check('captura declinada es rechazo', $r->estado === 'rechazado', $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [201, $orden('COMPLETED', $captura(['amount' => ['value' => '150.49']]))]]);
check('el monto capturado se informa para que la conciliacion lo compare', $r->estado === 'aprobado' && $r->monto === 15049, $r);
[$r] = $confirmar([[200, $orden('APPROVED')], [201, ['id' => '5O190127TN364715T', 'status' => 'COMPLETED']]]);
check('respuesta minima sin captura es desconocido', $r->estado === 'desconocido', $r);
[$r, $http] = $confirmar([], ['token' => 'tkn_test_abc']);
check('un token que no es orden no llama a PayPal', $r->estado === 'error' && $http->peticiones === [], $r);
$h = (new ClienteHttpFalso())->encolar(401, ['error' => 'invalid_client']);
$r = (new PaypalPasarela($h))->confirmarCobro($llavesPaypal(), $cobroUsd(), ['token' => '5O190127TN364715T']);
check('sin acceso es error y no captura', $r->estado === 'error' && count($h->peticiones) === 1, $r);

echo "\npaypal consultar, devolver y webhook\n";
[$paypal, $http] = $nuevoPaypal();
$http->encolar(200, $captura());
$r = $paypal->consultar($llavesPaypal(), '3C679366HH908993F');
check('consultar lee la captura y su intento', $r->estado === 'aprobado' && $r->idIntento === 124 && $r->monto === 15050 && $http->peticiones[1]['url'] === 'http://paypal-pruebas.test/v2/payments/captures/3C679366HH908993F', $r);
$http->encolar(200, $captura(['status' => 'REFUNDED']));
check('una captura devuelta sigue contando como cobrada', $paypal->consultar($llavesPaypal(), '3C679366HH908993F')->estado === 'aprobado');
$http->encolar(404, ['name' => 'RESOURCE_NOT_FOUND']);
check('consultar 404 es error', $paypal->consultar($llavesPaypal(), '3C679366HH908993F')->estado === 'error');
$http->encolar(500, []);
check('consultar 500 lanza', lanza(fn() => $paypal->consultar($llavesPaypal(), '3C679366HH908993F'), ApiError::class));
check('consultar una referencia rara no llama', $paypal->consultar($llavesPaypal(), 'chr_test_x')->estado === 'error' && count($http->peticiones) === 5);

$http->encolar(201, ['id' => '1JU08902781691411', 'status' => 'COMPLETED', 'amount' => ['value' => '150.50', 'currency_code' => 'USD']]);
$r = $paypal->devolver($llavesPaypal(), $cobroUsd(), '3C679366HH908993F', 'El cliente se arrepintió');
$p = $http->peticiones[5];
check('devolucion aprobada', $r->estado === 'aprobado' && $r->referencia === '1JU08902781691411' && $r->monto === 15050, $r);
check('la devolucion va por el total con nota e idempotencia', $p['url'] === 'http://paypal-pruebas.test/v2/payments/captures/3C679366HH908993F/refund' && $p['json'] === ['amount' => ['currency_code' => 'USD', 'value' => '150.50'], 'note_to_payer' => 'El cliente se arrepintió'] && $p['cabeceras']['PayPal-Request-Id'] === 'devolucion-' . str_repeat('a', 24) . '-124', $p);
$http->encolar(422, ['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'CAPTURE_FULLY_REFUNDED']]]);
$r = $paypal->devolver($llavesPaypal(), $cobroUsd(), '3C679366HH908993F', 'otra vez');
check('devolucion rechazada trae el motivo', $r->estado === 'rechazado' && $r->detalle === 'CAPTURE_FULLY_REFUNDED', $r);
$http->sinRed();
check('devolucion sin red lanza 502', lanza(fn() => $paypal->devolver($llavesPaypal(), $cobroUsd(), '3C679366HH908993F', 'x'), ApiError::class));

$e = $paypal->interpretarWebhook(['id' => 'WH-58D329510W468432D-8HN650336L201105X', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => $captura()]);
check('webhook de captura es relevante', $e !== null && $e->tipo === 'PAYMENT.CAPTURE.COMPLETED' && $e->referencia === '3C679366HH908993F' && $e->relevante, $e);
$e = $paypal->interpretarWebhook(['id' => 'WH-1', 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => ['id' => '5O190127TN364715T']]);
check('webhook de orden no es relevante', $e !== null && !$e->relevante && $e->referencia === null, $e);
check('webhook mal formado se descarta', $paypal->interpretarWebhook([]) === null && $paypal->interpretarWebhook(['id' => 'x y', 'event_type' => 'A']) === null && $paypal->interpretarWebhook(['id' => 'WH-1']) === null);
