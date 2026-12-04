<?php

echo "\ncheckout niubiz\n";
$ultimo = fn(array $lista) => $lista ? $lista[array_key_last($lista)] : null;
$autorizaciones = function () use ($tmp): array {
    $archivo = "$tmp/estado-niubiz.json";

    return is_file($archivo) ? (json_decode(file_get_contents($archivo), true)['autorizaciones'] ?? []) : [];
};
$sesiones = function () use ($tmp): array {
    $archivo = "$tmp/estado-niubiz.json";

    return is_file($archivo) ? array_values(json_decode(file_get_contents($archivo), true)['sesiones'] ?? []) : [];
};
$retorno = fn(array $p, int $i, array $campos, string $metodo = 'POST') => formulario("/publico/pagos/{$p['codigo']}/intentos/$i/retorno", $campos, $metodo, ipNueva());
$volver = fn(array $p, int $i) => "$urlPublica/pagar/$slugAlfa/{$p['codigo']}?intento=$i";

$p = $nuevo(['concepto' => 'Pedido niubiz']);
$r = espera('intento de niubiz 201', 201, $abrir($p['codigo'], 'niubiz'));
$i = $r['intento']['id'];
check('el intento de niubiz va por retorno', $r['intento']['pasarela'] === 'niubiz' && $r['intento']['flujo'] === 'retorno', $r['intento']);
$c = $r['checkout'];
check('checkout de niubiz con la forma del contrato', array_keys($c) === ['simulado', 'script', 'session_key', 'merchant_id', 'purchase_number', 'monto', 'moneda', 'expiracion_minutos', 'comercio', 'url_retorno', 'url_timeout'], array_keys($c));
check('valores del checkout de niubiz', $c['simulado'] === false && str_contains($c['script'], 'vnforapps.com') && strlen($c['session_key']) === 64 && $c['merchant_id'] === '456879852' && $c['purchase_number'] === (string) $i && $c['monto'] === '150.50' && $c['moneda'] === 'PEN' && is_int($c['expiracion_minutos']) && $c['comercio'] === mb_substr($empresaAlfa, 0, 25), $c);
check('las direcciones de retorno y de vuelta salen del servidor', $c['url_retorno'] === "http://127.0.0.1:$puerto/publico/pagos/{$p['codigo']}/intentos/$i/retorno" && $c['url_timeout'] === $volver($p, $i), $c);
$sesion = $ultimo($sesiones());
check('la sesion se pidio con el monto decimal del cobro y el correo', $sesion['merchant'] === '456879852' && $sesion['amount'] === 150.5 && $sesion['antifraud']['merchantDefineData']['MDD4'] === 'cliente@correo.com', $sesion);
check('niubiz recibe el numero de compra como id del intento', $intentoFila($i)['C_ESTADO'] === 'iniciado');

$r = $retorno($p, $i, []);
check('el retorno sin datos vuelve sin tocar el intento', $r['code'] === 303 && $r['location'] === $volver($p, $i) && $intentoFila($i)['C_ESTADO'] === 'iniciado' && $autorizaciones() === []);
$r = $retorno($p, $i, ['transactionToken' => 'tt-aprobado', 'channel' => 'web', 'customerEmail' => 'otro@correo.com', 'monto' => '1', 'amount' => '1']);
check('el retorno por formulario da 303 a la pagina del cliente', $r['code'] === 303 && $r['location'] === $volver($p, $i), $r);
$f = $fila($p['id']);
check('el cobro queda pagado por niubiz', $f['C_ESTADO'] === 'pagado' && $f['C_PASARELA'] === 'niubiz' && (int) $f['ID_INTENTO_PAGADO'] === $i, $f);
$aut = $ultimo($autorizaciones());
check('niubiz autorizo con el monto de la base y el intento como numero de compra', count($autorizaciones()) === 1 && $aut['merchant'] === '456879852' && $aut['order']['purchaseNumber'] === (string) $i && $aut['order']['amount'] === 150.5 && $aut['order']['currency'] === 'PEN' && $aut['order']['tokenId'] === 'tt-aprobado', $aut);
$d = $detalle($p['id']);
check('el panel ve la tarjeta enmascarada y la referencia', $d['intentos'][0]['estado'] === 'aprobado' && $d['intentos'][0]['tarjeta'] === '455170******8329' && $d['intentos'][0]['referencia'] !== null && $d['intentos'][0]['autorizacion'] !== null && $d['intentos'][0]['monto'] === 15050, $d['intentos'][0]);
$r = $retorno($p, $i, ['transactionToken' => 'tt-aprobado']);
check('repetir el retorno vuelve igual y no cobra de nuevo', $r['code'] === 303 && count($autorizaciones()) === 1 && $fila($p['id'])['C_ESTADO'] === 'pagado');
$r = $retorno($p, 999999, ['transactionToken' => 'tt-aprobado']);
check('retorno con un intento inexistente 404', $r['code'] === 404, $r);
$otro = $nuevo();
$r = $retorno($otro, $i, ['transactionToken' => 'tt-aprobado']);
check('retorno con el intento de otro cobro 404', $r['code'] === 404 && $fila($otro['id'])['C_ESTADO'] === 'pendiente', $r);
$r = formulario('/publico/pagos/' . bin2hex(random_bytes(12)) . "/intentos/$i/retorno", ['transactionToken' => 'tt-aprobado'], 'POST', ipNueva());
check('retorno con un cobro inexistente 404', $r['code'] === 404, $r);

echo "\ncheckout niubiz rechazo, sin respuesta y otro monto\n";
$p = $nuevo();
$i = $abrir($p['codigo'], 'niubiz')['body']['intento']['id'];
$r = $retorno($p, $i, ['transactionToken' => 'tt-rechazado', 'channel' => 'web']);
$x = $intentoFila($i);
check('niubiz rechaza y el cobro queda fallido', $r['code'] === 303 && $x['C_ESTADO'] === 'rechazado' && $fila($p['id'])['C_ESTADO'] === 'fallido' && str_contains($x['C_DETALLE'], '129'), [$r, $x]);
$r = $publico($p['codigo'], "?intento=$i")['body']['pago'];
check('la pagina del cliente ve el rechazo y puede reintentar', $r['intento']['estado'] === 'rechazado' && $r['estado'] === 'fallido' && count($r['pasarelas']) === 2, $r);
$i2 = $abrir($p['codigo'], 'niubiz')['body']['intento']['id'];
$r = $retorno($p, $i2, ['transactionToken' => 'tt-aprobado'], 'GET');
check('el retorno tambien llega por GET y el reintento paga', $r['code'] === 303 && $fila($p['id'])['C_ESTADO'] === 'pagado', $r);
check('el panel ve rechazado y aprobado', array_column($detalle($p['id'])['intentos'], 'estado') === ['rechazado', 'aprobado']);

$p = $nuevo();
$i = $abrir($p['codigo'], 'niubiz')['body']['intento']['id'];
$r = $retorno($p, $i, ['transactionToken' => 'tt-lento']);
$f = $fila($p['id']);
check('sin respuesta de niubiz queda desconocido y por revisar', $r['code'] === 303 && $intentoFila($i)['C_ESTADO'] === 'desconocido' && $f['C_ESTADO'] === 'pendiente' && (int) $f['F_REVISAR'] === 1 && $f['C_REVISAR_MOTIVO'] === "Cobro sin confirmar en el intento $i", [$r, $f]);
espera('mientras se verifica no se abre otro intento 409', 409, $abrir($p['codigo'], 'niubiz'));

$p = $nuevo();
$i = $abrir($p['codigo'], 'niubiz')['body']['intento']['id'];
$retorno($p, $i, ['transactionToken' => 'tt-otromonto']);
$f = $fila($p['id']);
check('otro monto de niubiz deja el intento en error y el cobro por revisar', $intentoFila($i)['C_ESTADO'] === 'error' && $f['C_ESTADO'] === 'pendiente' && (int) $f['F_REVISAR'] === 1 && $f['C_PASARELA'] === null, $f);

$p = $nuevo();
$i = $abrir($p['codigo'], 'niubiz')['body']['intento']['id'];
$retorno($p, $i, ['transactionToken' => 'tt-inexistente']);
check('un token que niubiz no conoce deja el intento en error sin pagar', $intentoFila($i)['C_ESTADO'] === 'error' && $fila($p['id'])['C_ESTADO'] === 'pendiente' && (int) $fila($p['id'])['F_REVISAR'] === 0);

echo "\ncheckout niubiz en dolares\n";
$p = $nuevo(['monto' => 5000, 'moneda' => 'USD', 'pasarelas' => ['niubiz']]);
$r = espera('intento en dolares 201', 201, $abrir($p['codigo'], 'niubiz'));
check('usa el comercio en dolares y el monto decimal', $r['checkout']['merchant_id'] === '456879853' && $r['checkout']['monto'] === '50.00' && $r['checkout']['moneda'] === 'USD', $r['checkout']);
$retorno($p, $r['intento']['id'], ['transactionToken' => 'tt-aprobado']);
$aut = $ultimo($autorizaciones());
check('niubiz autorizo en dolares con su comercio', $fila($p['id'])['C_ESTADO'] === 'pagado' && $aut['merchant'] === '456879853' && $aut['order']['currency'] === 'USD' && $aut['order']['amount'] === 50.0, $aut);
