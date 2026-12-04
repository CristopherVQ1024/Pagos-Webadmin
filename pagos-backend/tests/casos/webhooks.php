<?php

$wPago = fn() => $crear($tokenAlfa)['body']['pago'];
$wAbrir = fn(string $codigo) => http('POST', "/publico/pagos/$codigo/intentos", datos: ['pasarela' => 'culqi', 'correo' => 'cliente@correo.com'], ip: ipNueva())['body']['intento']['id'];
$wConfirmar = fn(string $codigo, int $id, string $token) => http('POST', "/publico/pagos/$codigo/intentos/$id/confirmar", datos: ['token' => $token], ip: ipNueva());
$wIntento = fn(int $id) => $pdo->query("SELECT * FROM T_PAGO_INTENTOS WHERE ID = $id")->fetch(PDO::FETCH_ASSOC);
$wPagoFila = fn(int $id) => $pdo->query("SELECT * FROM T_PAGOS WHERE ID = $id")->fetch(PDO::FETCH_ASSOC);
$wEvento = fn(string $id) => $pdo->query("SELECT * FROM T_WEBHOOK_EVENTOS WHERE C_EVENTO_ID = " . $pdo->quote($id))->fetch(PDO::FETCH_ASSOC);
$wCargo = function (int $idIntento) use ($tmp): ?string {
    $estado = json_decode((string) @file_get_contents("$tmp/estado-culqi.json"), true) ?: [];

    foreach ($estado['cargos'] ?? [] as $id => $cargo) {
        if (($cargo['metadata']['intento'] ?? null) === (string) $idIntento) {
            return $id;
        }
    }

    return null;
};
$clave = $pdo->query("SELECT C_WEBHOOK_CLAVE FROM T_CREDENCIALES WHERE ID_EMPRESA = $idAlfa AND C_PASARELA = 'culqi' AND C_AMBIENTE = 'pruebas'")->fetchColumn();
$aviso = fn(string $evento, string $tipo, ?string $cargo, string $ruta = '') => http('POST', $ruta ?: "/webhooks/culqi/$clave", datos: ['object' => 'event', 'id' => $evento, 'type' => $tipo, 'data' => json_encode(['object' => 'charge', 'id' => $cargo])], ip: ipNueva());

$r = espera('el panel muestra la direccion del webhook', 200, http('GET', '/pasarelas', $tokenAlfa));
$culqi = array_values(array_filter($r['pasarelas'], fn($p) => $p['id'] === 'culqi'))[0];
check('la direccion del webhook es la ruta que existe', $culqi['conexiones']['pruebas']['webhook_url'] === "http://127.0.0.1:$puerto/webhooks/culqi/$clave", $culqi['conexiones']['pruebas']['webhook_url']);

// el cargo se crea en culqi pero la respuesta no llega: el cobro queda desconocido y el webhook lo resuelve
$p = $wPago();
$i = $wAbrir($p['codigo']);
$r = espera('confirmar sin respuesta 200', 200, $wConfirmar($p['codigo'], $i, 'tkn_test_lento'));
check('sin respuesta queda desconocido y por revisar', $r['intento']['estado'] === 'desconocido' && (int) $wPagoFila($p['id'])['F_REVISAR'] === 1, $r);
$cargo = $wCargo($i);
check('culqi si creo el cargo', $cargo !== null);

$r = espera('aviso de cargo 200', 200, $aviso('evt_test_1', 'charge.creation.succesfull', $cargo));
check('el aviso se procesa', $r === ['status' => true, 'estado' => 'procesado'], $r);
$f = $wPagoFila($p['id']);
$fi = $wIntento($i);
check('el cobro queda pagado con el cargo de culqi', $f['C_ESTADO'] === 'pagado' && $fi['C_ESTADO'] === 'aprobado' && $fi['C_REFERENCIA_PASARELA'] === $cargo && (int) $f['ID_INTENTO_PAGADO'] === $i, [$f, $fi]);
check('ya no queda por revisar', (int) $f['F_REVISAR'] === 0 && $f['C_REVISAR_MOTIVO'] === null, $f);
$e = $wEvento('evt_test_1');
check('el evento queda registrado sin guardar el cuerpo', $e['C_ESTADO'] === 'procesado' && $e['C_REFERENCIA'] === $cargo && (int) $e['N_INTENTOS'] === 1 && $e['C_CUERPO'] === null && $e['D_PROCESADO'] !== null, $e);
$a = json_decode((string) $pdo->query("SELECT C_DETALLE FROM T_AUDITORIA WHERE C_ACCION = 'pago_aprobado' ORDER BY ID DESC LIMIT 1")->fetchColumn(), true);
check('la auditoria anota el origen webhook', ($a['origen'] ?? null) === 'webhook' && ($a['pago'] ?? null) === $p['id'] && ($a['intento'] ?? null) === $i, $a);

$r = espera('el mismo aviso otra vez 200', 200, $aviso('evt_test_1', 'charge.creation.succesfull', $cargo));
check('el repetido no se vuelve a procesar', $r['repetido'] === true && (int) $wEvento('evt_test_1')['N_INTENTOS'] === 2, $r);
$llamadas = count(json_decode(file_get_contents("$tmp/estado-culqi.json"), true)['llamadas']);
espera('otro evento del mismo cargo 200', 200, $aviso('evt_test_2', 'charge.status.changed', $cargo));
check('un cobro ya pagado no cambia', $wPagoFila($p['id'])['C_ESTADO'] === 'pagado' && $wIntento($i)['C_ESTADO'] === 'aprobado');

// un cargo ajeno no puede pagar un intento que ya tiene el suyo
$p2 = $wPago();
$i2 = $wAbrir($p2['codigo']);
espera('confirmar aprobado 200', 200, $wConfirmar($p2['codigo'], $i2, 'tkn_test_aprobado'));
$cargo2 = $wCargo($i2);
check('cada intento tiene su propio cargo', $cargo2 !== null && $cargo2 !== $cargo);

$r = espera('evento que no es de cargos 200', 200, $aviso('evt_test_3', 'order.status.changed', $cargo));
check('el evento ajeno se ignora sin consultar', $r['estado'] === 'ignorado' && $wEvento('evt_test_3')['C_ESTADO'] === 'ignorado', $r);

$r = espera('cargo que culqi no conoce 503', 503, $aviso('evt_test_4', 'charge.creation.succesfull', 'chr_test_noexiste123'));
check('queda en error para que culqi reintente', $r['status'] === false && $wEvento('evt_test_4')['C_ESTADO'] === 'error', $r);
espera('el reintento se vuelve a procesar 503', 503, $aviso('evt_test_4', 'charge.creation.succesfull', 'chr_test_noexiste123'));
check('el reintento suma intentos', (int) $wEvento('evt_test_4')['N_INTENTOS'] === 2);

espera('clave inexistente 404', 404, $aviso('evt_test_5', 'charge.creation.succesfull', $cargo, '/webhooks/culqi/' . str_repeat('a', 32)));
espera('clave de otra pasarela 404', 404, $aviso('evt_test_5', 'charge.creation.succesfull', $cargo, "/webhooks/paypal/$clave"));
espera('niubiz no tiene webhook 404', 404, http('POST', '/webhooks/niubiz/' . $pdo->query("SELECT C_WEBHOOK_CLAVE FROM T_CREDENCIALES WHERE ID_EMPRESA = $idAlfa AND C_PASARELA = 'niubiz' AND C_AMBIENTE = 'pruebas'")->fetchColumn(), datos: ['id' => 'x', 'type' => 'charge.x'], ip: ipNueva()));
espera('clave mal formada 404', 404, $aviso('evt_test_5', 'charge.creation.succesfull', $cargo, '/webhooks/culqi/NO'));
espera('aviso sin id 400', 400, http('POST', "/webhooks/culqi/$clave", datos: ['type' => 'charge.creation.succesfull'], ip: ipNueva()));
espera('aviso vacio 400', 400, http('POST', "/webhooks/culqi/$clave", ip: ipNueva()));
check('lo invalido no registra eventos', $wEvento('evt_test_5') === false);
espera('el webhook no pide sesion pero el panel si', 401, http('GET', '/pagos'));
