<?php

use App\Services\Pasarelas\CulqiPasarela;
use App\Support\ApiError;

$cargoBueno = fn(array $cambios = []) => array_replace_recursive([
    'object' => 'charge', 'id' => 'chr_test_AbC123xyz', 'amount' => 15050, 'currency_code' => 'PEN', 'reference_code' => 'ref12345', 'authorization_code' => 'a1b2c3',
    'source' => ['object' => 'token', 'card_number' => '411111******1111', 'iin' => ['card_brand' => 'Visa']],
    'outcome' => ['type' => 'venta_exitosa', 'code' => 'AUT0000', 'merchant_message' => 'Operacion autorizada', 'user_message' => 'Su compra ha sido exitosa.'],
    'metadata' => ['pago' => '15', 'intento' => '124', 'empresa' => '7'],
], $cambios);
$nuevoCulqi = function () {
    $http = new ClienteHttpFalso();

    return [new CulqiPasarela($http), $http];
};
$estadoDe = function (int $status, array|string $cuerpo, array $datos = ['token' => 'tkn_test_x']) use ($nuevoCulqi, $llaves) {
    [$p, $http] = $nuevoCulqi();
    $http->encolar($status, $cuerpo);

    return $p->confirmarCobro($llaves, cobroPrueba(), $datos);
};

echo "\nculqi formato y llaves\n";
[$culqi, $http] = $nuevoCulqi();
$pk = 'pk_test_abcdef123456';
$sk = 'sk_test_abcdef123456';
check('culqi acepta llaves de pruebas', !lanza(fn() => $culqi->revisarFormato(['llave_publica' => $pk], ['llave_secreta' => $sk], 'pruebas'), ApiError::class));
check('culqi acepta llaves de produccion', !lanza(fn() => $culqi->revisarFormato(['llave_publica' => 'pk_live_abcdef123456'], ['llave_secreta' => 'sk_live_abcdef123456'], 'produccion'), ApiError::class));
foreach (['pk_live en pruebas' => [['llave_publica' => 'pk_live_abcdef123456'], ['llave_secreta' => $sk], 'pruebas'], 'sk_live en pruebas' => [['llave_publica' => $pk], ['llave_secreta' => 'sk_live_abcdef123456'], 'pruebas'], 'test en produccion' => [['llave_publica' => $pk], ['llave_secreta' => $sk], 'produccion'], 'sin secreta' => [['llave_publica' => $pk], [], 'pruebas'], 'sin publica' => [[], ['llave_secreta' => $sk], 'pruebas'], 'formato roto' => [['llave_publica' => 'pk_test_'], ['llave_secreta' => $sk], 'pruebas'], 'secreta como publica' => [['llave_publica' => $sk], ['llave_secreta' => $sk], 'pruebas'], 'valor en arreglo' => [['llave_publica' => [$pk]], ['llave_secreta' => $sk], 'pruebas']] as $nombre => $args) {
    check("culqi rechaza $nombre", lanza(fn() => $culqi->revisarFormato(...$args), ApiError::class));
}
$mensaje = '';
try {
    $culqi->revisarFormato(['llave_publica' => $pk], ['llave_secreta' => 'sk_test_corta'], 'pruebas');
} catch (ApiError $e) {
    $mensaje = $e->getMessage();
}
check('el mensaje de formato no repite el valor', $mensaje !== '' && !str_contains($mensaje, 'sk_test_corta'), $mensaje);
check('culqi capacidades y monedas', $culqi->capacidades() === ['devolucion' => true, 'webhook' => true, 'minimos' => ['PEN' => 600, 'USD' => 300]] && $culqi->monedas([]) === ['PEN', 'USD'] && $culqi->flujo() === 'token');
check('culqi campos completos', array_keys($culqi->campos()[0]) === ['clave', 'etiqueta', 'secreto', 'obligatorio', 'patron', 'ayuda', 'ejemplo'] && array_column($culqi->campos(), 'secreto', 'clave') === ['llave_publica' => false, 'llave_secreta' => true]);

$http->encolar(200, ['data' => [], 'total' => 0]);
check('validar con 200 es valida', !lanza(fn() => $culqi->validarCredenciales($llaves), ApiError::class));
check('validar pide events con la secreta', $http->peticiones[0]['metodo'] === 'GET' && $http->peticiones[0]['url'] === 'http://culqi.test/v2/events?limit=1' && $http->peticiones[0]['cabeceras']['Authorization'] === "Bearer $secretoPrueba");
foreach ([401 => 422, 403 => 422, 500 => 502, 429 => 502] as $status => $esperado) {
    $http->encolar($status, ['object' => 'error']);
    try {
        $culqi->validarCredenciales($llaves);
        check("validar con $status lanza", false);
    } catch (ApiError $e) {
        check("validar con $status da {$e->status}", $e->status === $esperado && !str_contains($e->getMessage(), $secretoPrueba));
    }
}
$http->sinRed();
try {
    $culqi->validarCredenciales($llaves);
} catch (ApiError $e) {
    check('validar sin red da 502', $e->status === 502);
}
$checkout = $culqi->prepararCheckout($llaves, cobroPrueba());
check('checkout de culqi no usa la red y trae lo del contrato', count($http->peticiones) === 6 && $checkout === ['simulado' => false, 'script' => 'https://js.culqi.com/checkout-js', 'llave_publica' => $pk, 'titulo' => 'Bodega Ana', 'descripcion' => 'Pedido 1001', 'monto' => 15050, 'moneda' => 'PEN', 'correo' => 'ana@correo.com'], $checkout);

echo "\nculqi cobros\n";
[$culqi, $http] = $nuevoCulqi();
$http->encolar(201, $cargoBueno());
$r = $culqi->confirmarCobro($llaves, cobroPrueba(), ['token' => 'tkn_test_abc', 'monto' => 1]);
$peticion = $http->peticiones[0];
check('cargo aprobado', $r->estado === 'aprobado' && $r->referencia === 'chr_test_AbC123xyz' && $r->autorizacion === 'a1b2c3' && $r->monto === 15050 && $r->moneda === 'PEN' && $r->idIntento === 124 && $r->mensaje === 'Su compra ha sido exitosa.', $r);
check('el resumen es una lista blanca', $r->resumen === ['tarjeta' => '411111******1111', 'marca' => 'Visa', 'codigo' => 'AUT0000'], $r->resumen);
check('el cargo se envia con el monto de la base', $peticion['url'] === 'http://culqi.test/v2/charges' && $peticion['json']['amount'] === 15050 && $peticion['json']['currency_code'] === 'PEN' && $peticion['json']['email'] === 'ana@correo.com' && $peticion['json']['source_id'] === 'tkn_test_abc' && $peticion['json']['capture'] === true && !isset($peticion['json']['monto']), $peticion['json']);
check('el cargo lleva metadata y descripcion', $peticion['json']['metadata'] === ['pago' => '15', 'intento' => '124', 'empresa' => '7'] && $peticion['json']['description'] === 'Pedido 1001' && !isset($peticion['json']['authentication_3DS']));
$http->encolar(201, $cargoBueno());
$culqi->confirmarCobro($llaves, cobroPrueba(['concepto' => str_repeat('ñ', 100)]), ['token' => 'tkn_test_abc']);
$http->encolar(201, $cargoBueno());
$culqi->confirmarCobro($llaves, cobroPrueba(['concepto' => 'ab']), ['token' => 'tkn_test_abc']);
check('la descripcion se corta a 80 y se omite si es muy corta', mb_strlen($http->peticiones[1]['json']['description']) === 80 && !isset($http->peticiones[2]['json']['description']));
$http->encolar(201, $cargoBueno());
$culqi->confirmarCobro($llaves, cobroPrueba(), ['token' => 'tkn_test_abc', 'autenticacion' => ['cavv' => 'abc', 'eci' => '05', 'xid' => 'x', 'protocolVersion' => '2.2.0', 'directoryServerTransactionId' => 99, 'extra' => 'no', 'anidado' => ['a']]]);
check('autenticacion 3ds pasa solo los campos permitidos', $http->peticiones[3]['json']['authentication_3DS'] === ['xid' => 'x', 'cavv' => 'abc', 'directoryServerTransactionId' => '99', 'eci' => '05', 'protocolVersion' => '2.2.0'], $http->peticiones[3]['json']);
$http->encolar(201, $cargoBueno(['source' => ['card_number' => '4111111111111111']]));
$r = $culqi->confirmarCobro($llaves, cobroPrueba(), ['token' => 'tkn_test_abc']);
check('una tarjeta sin enmascarar no se guarda', !isset($r->resumen['tarjeta']), $r->resumen);

$rechazo = ['object' => 'error', 'type' => 'card_error', 'charge_id' => 'chr_test_Rech1', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'merchant_message' => 'Fondos insuficientes.', 'user_message' => 'Su tarjeta no tiene fondos suficientes.'];
$r = $estadoDe(402, $rechazo);
check('card_error es rechazado con mensaje del cliente y detalle', $r->estado === 'rechazado' && $r->referencia === 'chr_test_Rech1' && $r->mensaje === 'Su tarjeta no tiene fondos suficientes.' && str_contains($r->detalle, 'Fondos insuficientes') && str_contains($r->detalle, 'insufficient_funds') && $r->resumen === ['codigo' => 'insufficient_funds'], $r);
$r = $estadoDe(200, ['user_message' => 'El usuario necesita autenticarse', 'action_code' => 'REVIEW']);
check('action_code REVIEW pide 3ds', $r->estado === 'requiere_accion' && $r->accion === ['tipo' => 'culqi_3ds']);
foreach (['parameter_error' => 422, 'authentication_error' => 401, 'invalid_request_error' => 400, 'resource_error' => 404, 'limit_api_error' => 429] as $tipo => $status) {
    $r = $estadoDe($status, ['object' => 'error', 'type' => $tipo, 'merchant_message' => 'El campo amount es invalido']);
    check("$tipo es error y no cobro", $r->estado === 'error' && $r->detalle === 'El campo amount es invalido', $r);
}
check('api_error es desconocido', $estadoDe(500, ['object' => 'error', 'type' => 'api_error'])->estado === 'desconocido');
check('503 sin cuerpo es desconocido', $estadoDe(503, '')->estado === 'desconocido');
check('201 con cuerpo malformado es desconocido', $estadoDe(201, 'no es json')->estado === 'desconocido');
check('201 sin campos es desconocido', $estadoDe(201, [])->estado === 'desconocido');
check('201 con objeto raro es desconocido', $estadoDe(201, ['object' => 'order', 'id' => 'ord_test_1'])->estado === 'desconocido');
check('404 sin forma conocida es error', $estadoDe(404, 'no encontrado')->estado === 'error');
check('un cargo con outcome distinto de exitoso no se aprueba', $estadoDe(201, $cargoBueno(['outcome' => ['type' => 'venta_denegada']]))->estado === 'rechazado');
[$culqi, $http] = $nuevoCulqi();
$http->sinRed();
$r = $culqi->confirmarCobro($llaves, cobroPrueba(), ['token' => 'tkn_test_abc']);
check('falla de red al cobrar es desconocido', $r->estado === 'desconocido' && $r->referencia === null);
$r = $culqi->confirmarCobro($llaves, cobroPrueba(), []);
check('sin token da error y no llama a la red', $r->estado === 'error' && count($http->peticiones) === 1);
check('token que no es texto da error', $culqi->confirmarCobro($llaves, cobroPrueba(), ['token' => ['a']])->estado === 'error' && count($http->peticiones) === 1);

echo "\nculqi consulta devolucion y webhook\n";
$http->encolar(200, $cargoBueno());
$r = $culqi->consultar($llaves, 'chr_test_AbC123xyz');
check('consultar lee el cargo', $r->estado === 'aprobado' && $r->idIntento === 124 && $http->peticiones[1]['metodo'] === 'GET' && $http->peticiones[1]['url'] === 'http://culqi.test/v2/charges/chr_test_AbC123xyz');
$antes = count($http->peticiones);
check('consultar con id raro no sale a la red', $culqi->consultar($llaves, 'chr_test_x/../refunds')->estado === 'error' && $culqi->consultar($llaves, 'cualquier cosa')->estado === 'error' && count($http->peticiones) === $antes);
$http->encolar(404, ['object' => 'error', 'type' => 'resource_error']);
check('consultar un cargo inexistente es error', $culqi->consultar($llaves, 'chr_test_NoExiste1')->estado === 'error');
foreach ([500, 401] as $status) {
    $http->encolar($status, '');
    try {
        $culqi->consultar($llaves, 'chr_test_AbC123xyz');
        check("consultar con $status lanza", false);
    } catch (ApiError $e) {
        check("consultar con $status da 502", $e->status === 502);
    }
}
$http->sinRed();
check('consultar sin red da 502', lanza(fn() => $culqi->consultar($llaves, 'chr_test_AbC123xyz'), ApiError::class));

$http->encolar(201, ['object' => 'refund', 'id' => 'ref_test_Dev123', 'charge_id' => 'chr_test_AbC123xyz', 'amount' => 15050, 'status' => 'completa']);
$r = $culqi->devolver($llaves, cobroPrueba(), 'chr_test_AbC123xyz', 'cliente lo pidio');
$ultima = end($http->peticiones);
check('devolucion aprobada', $r->estado === 'aprobado' && $r->referencia === 'ref_test_Dev123' && $ultima['url'] === 'http://culqi.test/v2/refunds' && $ultima['json'] === ['amount' => 15050, 'charge_id' => 'chr_test_AbC123xyz', 'reason' => 'solicitud_comprador'], $ultima);
$http->encolar(201, ['object' => 'refund', 'id' => 'ref_test_Pend12', 'status' => 'Pendiente']);
check('devolucion pendiente se acepta', $culqi->devolver($llaves, cobroPrueba(), 'chr_test_AbC123xyz', 'm')->estado === 'aprobado');
$http->encolar(201, ['object' => 'refund', 'id' => 'ref_test_Rech12', 'status' => 'Rechazado']);
check('devolucion con estado rechazado', $culqi->devolver($llaves, cobroPrueba(), 'chr_test_AbC123xyz', 'm')->estado === 'rechazado');
$http->encolar(422, ['object' => 'error', 'type' => 'parameter_error', 'merchant_message' => 'El cargo ya fue devuelto']);
$r = $culqi->devolver($llaves, cobroPrueba(), 'chr_test_AbC123xyz', 'm');
check('devolucion rechazada por culqi', $r->estado === 'rechazado' && $r->detalle === 'El cargo ya fue devuelto');
$http->encolar(500, '');
check('devolucion con 500 da 502', lanza(fn() => $culqi->devolver($llaves, cobroPrueba(), 'chr_test_AbC123xyz', 'm'), ApiError::class));
$http->sinRed();
try {
    $culqi->devolver($llaves, cobroPrueba(), 'chr_test_AbC123xyz', 'm');
} catch (ApiError $e) {
    check('devolucion sin red da 502 con mensaje propio', $e->status === 502 && str_contains($e->getMessage(), 'revisa su panel'));
}

$evento = ['object' => 'event', 'id' => 'evt_test_Ab12Cd34', 'type' => 'charge.creation.succeeded', 'creation_date' => 1547246714217];
$e = $culqi->interpretarWebhook($evento + ['data' => json_encode($cargoBueno())]);
check('webhook con data como texto json', $e !== null && $e->id === 'evt_test_Ab12Cd34' && $e->tipo === 'charge.creation.succeeded' && $e->referencia === 'chr_test_AbC123xyz' && $e->relevante, $e);
$e = $culqi->interpretarWebhook($evento + ['data' => $cargoBueno()]);
check('webhook con data como objeto', $e !== null && $e->referencia === 'chr_test_AbC123xyz' && $e->relevante);
$e = $culqi->interpretarWebhook(['id' => 'evt_test_Zz99', 'type' => 'token.creation.succeeded', 'data' => json_encode(['object' => 'token', 'id' => 'tkn_test_1'])]);
check('webhook de token no es relevante', $e !== null && !$e->relevante && $e->referencia === null);
$e = $culqi->interpretarWebhook(['id' => 'evt_test_Zz98', 'type' => 'charge.creation.failed', 'data' => 'no json']);
check('webhook de cargo sin id legible no es relevante', $e !== null && !$e->relevante);
check('webhook sin id o tipo es nulo', $culqi->interpretarWebhook(['type' => 'charge.creation.succeeded']) === null && $culqi->interpretarWebhook(['id' => 'evt_1']) === null && $culqi->interpretarWebhook([]) === null);
check('webhook con id raro es nulo', $culqi->interpretarWebhook(['id' => "x'; DROP", 'type' => 'charge.x']) === null && $culqi->interpretarWebhook(['id' => str_repeat('a', 101), 'type' => 'charge.x']) === null && $culqi->interpretarWebhook(['id' => ['a'], 'type' => 'charge.x']) === null);
