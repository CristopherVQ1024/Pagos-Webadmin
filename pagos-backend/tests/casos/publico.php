<?php

echo "\ncheckout culqi\n";
$empresaAlfa = $pdo->query("SELECT C_NOMBRE FROM T_EMPRESAS WHERE ID = $idAlfa")->fetchColumn();
$estadoFalso = function (string $pasarela) use ($tmp): array {
    $archivo = "$tmp/estado-$pasarela.json";

    return is_file($archivo) ? json_decode(file_get_contents($archivo), true) : ['llamadas' => []];
};
$cargosDe = fn(int $idIntento) => array_values(array_filter($estadoFalso('culqi')['llamadas'], fn($l) => $l['metodo'] === 'POST' && $l['path'] === '/charges' && ($l['body']['metadata']['intento'] ?? null) === (string) $idIntento));
$nuevo = fn(array $extra = [], ?int $destino = null) => $crear($tokenAlfa, $extra, $destino)['body']['pago'];
$publico = fn(string $codigo, string $q = '', ?int $destino = null) => http('GET', "/publico/pagos/$codigo$q", ip: ipNueva(), puertoDestino: $destino);
$abrir = fn(string $codigo, string $pasarela = 'culqi', ?int $destino = null) => http('POST', "/publico/pagos/$codigo/intentos", datos: ['pasarela' => $pasarela, 'correo' => 'cliente@correo.com'], ip: ipNueva(), puertoDestino: $destino);
$confirmar = fn(string $codigo, int $id, array $datos, ?int $destino = null) => http('POST', "/publico/pagos/$codigo/intentos/$id/confirmar", datos: $datos, ip: ipNueva(), puertoDestino: $destino);
$intentoFila = fn(int $id) => $pdo->query("SELECT * FROM T_PAGO_INTENTOS WHERE ID = $id")->fetch(PDO::FETCH_ASSOC);
$detalle = fn(int $id) => http('GET', "/pagos/$id", $tokenAlfa)['body']['pago'];
$pasado = fn(int $segundos) => date('Y-m-d H:i:s', time() - $segundos);

$p = $nuevo(['concepto' => 'Pedido 2001', 'cliente_correo' => 'secreto@cliente.com', 'cliente_nombre' => 'Nombre Privado']);
$r = espera('consulta publica 200', 200, $publico($p['codigo']));
$pp = $r['pago'];
check('el cobro publico tiene la forma del contrato', array_keys($pp) === ['codigo', 'empresa', 'concepto', 'monto', 'moneda', 'estado', 'vencido', 'expira_en', 'ambiente', 'modo', 'pasarelas', 'intento'], array_keys($pp));
check('datos del cobro y de la empresa', $pp['empresa'] === ['nombre' => $empresaAlfa, 'slug' => $slugAlfa] && $pp['monto'] === 15050 && $pp['moneda'] === 'PEN' && $pp['estado'] === 'pendiente' && $pp['vencido'] === false && $pp['ambiente'] === 'pruebas' && $pp['modo'] === 'real' && $pp['intento'] === null && $pp['expira_en'] === null, $pp);
check('ofrece culqi y niubiz con su flujo', $pp['pasarelas'] === [['id' => 'culqi', 'nombre' => 'Culqi', 'flujo' => 'token'], ['id' => 'niubiz', 'nombre' => 'Niubiz', 'flujo' => 'retorno']], $pp['pasarelas']);
check('no expone el correo ni el nombre del cliente', !str_contains($r['raw'], 'secreto@cliente.com') && !str_contains($r['raw'], 'Nombre Privado'));
espera('cobro inexistente 404', 404, $publico(bin2hex(random_bytes(12))));
espera('codigo mal formado 404', 404, http('GET', '/publico/pagos/ABC', ip: ipNueva()));
espera('la consulta publica no pide token pero la del panel si', 401, http('GET', "/pagos/{$p['id']}"));

foreach (['sin cuerpo' => [], 'pasarela inexistente' => ['pasarela' => 'mercadopago', 'correo' => 'a@b.com'], 'pasarela como arreglo' => ['pasarela' => ['culqi'], 'correo' => 'a@b.com'], 'sin correo' => ['pasarela' => 'culqi'], 'correo invalido' => ['pasarela' => 'culqi', 'correo' => 'x']] as $nombre => $cuerpo) {
    espera("intento $nombre 422", 422, http('POST', "/publico/pagos/{$p['codigo']}/intentos", datos: $cuerpo, ip: ipNueva()));
}
espera('intento sobre cobro inexistente 404', 404, http('POST', '/publico/pagos/' . bin2hex(random_bytes(12)) . '/intentos', datos: ['pasarela' => 'culqi', 'correo' => 'a@b.com'], ip: ipNueva()));
check('lo invalido no crea intentos', (int) $pdo->query("SELECT COUNT(*) FROM T_PAGO_INTENTOS WHERE ID_PAGO = {$p['id']}")->fetchColumn() === 0);
$solo = $nuevo(['pasarelas' => ['niubiz']]);
espera('una pasarela no permitida en el cobro 422', 422, $abrir($solo['codigo'], 'culqi'));
check('el cobro limitado a niubiz solo la ofrece', array_column($publico($solo['codigo'])['body']['pago']['pasarelas'], 'id') === ['niubiz']);

$r = espera('crear intento 201', 201, $abrir($p['codigo'], 'culqi', null));
check('respuesta de intento con checkout', array_keys($r) === ['status', 'intento', 'checkout'] && array_keys($r['intento']) === ['id', 'pasarela', 'flujo', 'expira_en'] && $r['intento']['pasarela'] === 'culqi' && $r['intento']['flujo'] === 'token', $r);
check('checkout de culqi', $r['checkout'] === ['simulado' => false, 'script' => 'https://js.culqi.com/checkout-js', 'llave_publica' => $pkBueno, 'titulo' => $empresaAlfa, 'descripcion' => 'Pedido 2001', 'monto' => 15050, 'moneda' => 'PEN', 'correo' => 'cliente@correo.com'], $r['checkout']);
$idI = $r['intento']['id'];
$i = $intentoFila($idI);
check('el intento queda iniciado con el monto del cobro', $i['C_ESTADO'] === 'iniciado' && (int) $i['N_MONTO'] === 15050 && $i['C_MONEDA'] === 'PEN' && $i['C_PASARELA'] === 'culqi' && $i['C_CORREO_PAGADOR'] === 'cliente@correo.com' && $i['C_IP'] !== null && strtotime($i['D_EXPIRA']) > time() + 1500, $i);
check('el cobro cuenta el intento', (int) $fila($p['id'])['N_INTENTOS'] === 1);
$r = espera('consulta con intento', 200, $publico($p['codigo'], "?intento=$idI"));
check('el intento aparece con su estado', $r['pago']['intento'] === ['id' => $idI, 'pasarela' => 'culqi', 'estado' => 'iniciado', 'mensaje' => null, 'accion' => null], $r['pago']['intento']);
check('un intento ajeno no aparece', $publico($solo['codigo'], "?intento=$idI")['body']['pago']['intento'] === null);
foreach (['sin token' => [], 'token como arreglo' => ['token' => ['x']], 'token vacio' => ['token' => ' '], 'autenticacion como texto' => ['token' => 'tkn_test_aprobado', 'autenticacion' => 'x']] as $nombre => $cuerpo) {
    espera("confirmar $nombre 422", 422, $confirmar($p['codigo'], $idI, $cuerpo));
}
check('lo invalido no gasta el intento', $intentoFila($idI)['C_ESTADO'] === 'iniciado' && $cargosDe($idI) === []);
espera('confirmar un intento inexistente 404', 404, $confirmar($p['codigo'], 999999, ['token' => 'tkn_test_aprobado']));
espera('confirmar con el intento de otro cobro 404', 404, $confirmar($solo['codigo'], $idI, ['token' => 'tkn_test_aprobado']));
$r = espera('confirmar aprobado 200', 200, $confirmar($p['codigo'], $idI, ['token' => 'tkn_test_aprobado', 'monto' => 1, 'moneda' => 'USD']));
check('respuesta con cobro pagado e intento aprobado', array_keys($r) === ['status', 'pago', 'intento'] && $r['pago']['estado'] === 'pagado' && $r['pago']['pasarelas'] === [] && $r['intento']['estado'] === 'aprobado' && $r['intento']['id'] === $idI && $r['pago']['intento'] === $r['intento'], $r);
$cargos = $cargosDe($idI);
check('culqi recibio el monto y la moneda de la base y no los del cliente', count($cargos) === 1 && $cargos[0]['body']['amount'] === 15050 && $cargos[0]['body']['currency_code'] === 'PEN' && $cargos[0]['body']['email'] === 'cliente@correo.com' && $cargos[0]['body']['source_id'] === 'tkn_test_aprobado' && $cargos[0]['body']['capture'] === true && $cargos[0]['auth'] === "Bearer $skBueno", $cargos);
$f = $fila($p['id']);
check('el cobro queda pagado con su intento y pasarela', $f['C_ESTADO'] === 'pagado' && $f['C_PASARELA'] === 'culqi' && (int) $f['ID_INTENTO_PAGADO'] === $idI && $f['D_PAGADO'] !== null && (int) $f['F_REVISAR'] === 0, $f);
$i = $intentoFila($idI);
check('el intento guarda referencia, autorizacion y tarjeta enmascarada', $i['C_ESTADO'] === 'aprobado' && str_starts_with($i['C_REFERENCIA_PASARELA'], 'chr_test_') && $i['C_AUTORIZACION'] !== null && str_contains($i['C_RESUMEN'], '411111******1111') && !str_contains(implode(' ', $i), 'tkn_test'), $i);
$d = $detalle($p['id']);
check('el panel ve el intento aprobado', $d['estado'] === 'pagado' && $d['pasarela'] === 'culqi' && $d['pagado_en'] !== null && $d['intentos'][0]['estado'] === 'aprobado' && $d['intentos'][0]['tarjeta'] === '411111******1111' && $d['intentos'][0]['marca'] === 'Visa' && $d['intentos'][0]['monto'] === 15050 && $d['intentos'][0]['correo_pagador'] === 'cliente@correo.com' && str_starts_with($d['intentos'][0]['referencia'], 'chr_test_'), $d);
espera('confirmar dos veces 409', 409, $confirmar($p['codigo'], $idI, ['token' => 'tkn_test_aprobado']));
check('la segunda confirmacion no cobra de nuevo', count($cargosDe($idI)) === 1);
espera('intento sobre un cobro pagado 409', 409, $abrir($p['codigo']));
espera('anular un cobro pagado 409', 409, http('POST', "/pagos/{$p['id']}/anular", $tokenAlfa));
$r = espera('la consulta publica de un cobro pagado', 200, $publico($p['codigo']));
check('queda pagado y sin formas de pago', $r['pago']['estado'] === 'pagado' && $r['pago']['pasarelas'] === []);

echo "\ncheckout culqi rechazo y reintento\n";
$p = $nuevo();
$i1 = $abrir($p['codigo'])['body']['intento']['id'];
$r = espera('confirmar rechazado 200', 200, $confirmar($p['codigo'], $i1, ['token' => 'tkn_test_rechazado']));
check('el rechazo es parte del resultado y deja el cobro fallido', $r['intento']['estado'] === 'rechazado' && $r['intento']['mensaje'] === 'Su tarjeta no tiene fondos suficientes.' && $r['pago']['estado'] === 'fallido' && count($r['pago']['pasarelas']) === 2, $r);
check('el detalle para la empresa queda en el intento', str_contains((string) $intentoFila($i1)['C_DETALLE'], 'Fondos insuficientes'));
espera('un intento rechazado no se confirma de nuevo 409', 409, $confirmar($p['codigo'], $i1, ['token' => 'tkn_test_aprobado']));
$i2 = espera('reintentar crea otro intento 201', 201, $abrir($p['codigo']))['intento']['id'];
check('el cobro cuenta dos intentos y el primero sigue rechazado', (int) $fila($p['id'])['N_INTENTOS'] === 2 && $intentoFila($i1)['C_ESTADO'] === 'rechazado' && $i2 !== $i1);
$r = espera('confirmar aprobado tras el rechazo', 200, $confirmar($p['codigo'], $i2, ['token' => 'tkn_test_aprobado']));
check('el cobro fallido pasa a pagado', $r['pago']['estado'] === 'pagado' && $fila($p['id'])['C_ESTADO'] === 'pagado');
check('el panel ve los dos intentos en orden', array_column($detalle($p['id'])['intentos'], 'estado') === ['rechazado', 'aprobado']);

echo "\ncheckout culqi concurrencia\n";
$p = $nuevo();
$i = $abrir($p['codigo'])['body']['intento']['id'];
$rutaConfirmar = "/publico/pagos/{$p['codigo']}/intentos/$i/confirmar";
$respuestas = paralelo(array_map(fn() => ['POST', $rutaConfirmar, ['token' => 'tkn_test_aprobado'], ipNueva()], range(1, 4)));
$codigos = array_column($respuestas, 'code');
sort($codigos);
check('cuatro confirmaciones a la vez dan un 200 y tres 409', $codigos === [200, 409, 409, 409], $codigos);
check('culqi cobro una sola vez', count($cargosDe($i)) === 1);
check('el cobro queda pagado una vez', $fila($p['id'])['C_ESTADO'] === 'pagado' && $intentoFila($i)['C_ESTADO'] === 'aprobado');
$p = $nuevo();
$respuestas = paralelo(array_map(fn() => ['POST', "/publico/pagos/{$p['codigo']}/intentos", ['pasarela' => 'culqi', 'correo' => 'cliente@correo.com'], ipNueva()], range(1, 3)));
check('tres intentos a la vez se crean', array_column($respuestas, 'code') === [201, 201, 201], array_column($respuestas, 'code'));
$estados = $pdo->query("SELECT C_ESTADO, COUNT(*) FROM T_PAGO_INTENTOS WHERE ID_PAGO = {$p['id']} GROUP BY C_ESTADO")->fetchAll(PDO::FETCH_KEY_PAIR);
check('queda un solo intento abierto y el cobro los cuenta', $estados === ['cancelado' => 2, 'iniciado' => 1] && (int) $fila($p['id'])['N_INTENTOS'] === 3, $estados);

echo "\ncheckout culqi sin respuesta y otro monto\n";
$p = $nuevo();
$i = $abrir($p['codigo'])['body']['intento']['id'];
$r = espera('confirmar lento 200', 200, $confirmar($p['codigo'], $i, ['token' => 'tkn_test_lento']));
check('sin respuesta queda desconocido y el cobro sin pagar', $r['intento']['estado'] === 'desconocido' && $r['pago']['estado'] === 'pendiente', $r);
$f = $fila($p['id']);
check('el cobro queda por revisar con el motivo', (int) $f['F_REVISAR'] === 1 && $f['C_REVISAR_MOTIVO'] === "Cobro sin confirmar en el intento $i" && $f['C_ESTADO'] === 'pendiente', $f);
$r = espera('intento nuevo mientras se verifica 409', 409, $abrir($p['codigo']));
check('el mensaje explica la espera', str_contains($r['error'], 'verificando'), $r);
espera('marcar revisado', 200, http('POST', "/pagos/{$p['id']}/revisado", $tokenAlfa));
espera('el bloqueo sigue aunque se marque revisado 409', 409, $abrir($p['codigo']));
$pdo->exec("UPDATE T_PAGO_INTENTOS SET D_UPDATE = '{$pasado(1200)}' WHERE ID = $i");
espera('pasados 15 minutos se puede intentar de nuevo', 201, $abrir($p['codigo']));
$p = $nuevo();
$i = $abrir($p['codigo'])['body']['intento']['id'];
$r = espera('confirmar con otro monto 200', 200, $confirmar($p['codigo'], $i, ['token' => 'tkn_test_otromonto']));
$f = $fila($p['id']);
check('otro monto deja el intento en error y el cobro por revisar sin pagar', $r['intento']['estado'] === 'error' && $f['C_ESTADO'] === 'pendiente' && (int) $f['F_REVISAR'] === 1 && str_contains($f['C_REVISAR_MOTIVO'], 'Monto distinto') && $f['C_PASARELA'] === null && $intentoFila($i)['C_DETALLE'] === 'Monto distinto al esperado', [$r, $f]);

echo "\ncheckout vencido anulado y tope\n";
$p = $nuevo(['expira_horas' => 24]);
$pdo->exec("UPDATE T_PAGOS SET D_EXPIRA = '{$pasado(60)}' WHERE ID = {$p['id']}");
$r = $publico($p['codigo'])['body']['pago'];
check('el enlace vencido se informa sin cambiar de estado', $r['vencido'] === true && $r['estado'] === 'pendiente' && $r['pasarelas'] === [], $r);
espera('intento sobre un enlace vencido 409', 409, $abrir($p['codigo']));
check('el panel lo marca vencido', $detalle($p['id'])['vencido'] === true && $detalle($p['id'])['estado'] === 'pendiente');
$p = $nuevo();
$i = $abrir($p['codigo'])['body']['intento']['id'];
$pdo->exec("UPDATE T_PAGO_INTENTOS SET D_EXPIRA = '{$pasado(60)}' WHERE ID = $i");
espera('confirmar un intento vencido 409', 409, $confirmar($p['codigo'], $i, ['token' => 'tkn_test_aprobado']));
$p = $nuevo();
$i = $abrir($p['codigo'])['body']['intento']['id'];
espera('anular con un intento abierto', 200, http('POST', "/pagos/{$p['id']}/anular", $tokenAlfa));
check('el intento abierto queda cancelado', $intentoFila($i)['C_ESTADO'] === 'cancelado');
espera('confirmar tras anular 409', 409, $confirmar($p['codigo'], $i, ['token' => 'tkn_test_aprobado']));
espera('intento sobre un cobro anulado 409', 409, $abrir($p['codigo']));
check('la consulta publica dice anulado', $publico($p['codigo'])['body']['pago']['estado'] === 'anulado');
$p = $nuevo();

for ($n = 1; $n <= 8; $n++) {
    $r = $abrir($p['codigo']);

    if ($r['code'] !== 201) {
        break;
    }
}
check('el cobro admite ocho intentos', $n === 8 && $r['code'] === 201, $r);
espera('el noveno intento 429', 429, $abrir($p['codigo']));
$estados = $pdo->query("SELECT C_ESTADO, COUNT(*) FROM T_PAGO_INTENTOS WHERE ID_PAGO = {$p['id']} GROUP BY C_ESTADO")->fetchAll(PDO::FETCH_KEY_PAIR);
check('quedan siete cancelados y uno abierto', $estados === ['cancelado' => 7, 'iniciado' => 1] && (int) $fila($p['id'])['N_INTENTOS'] === 8, $estados);

echo "\ncheckout procesando por mucho tiempo\n";
$p = $nuevo();
$i = $abrir($p['codigo'])['body']['intento']['id'];
$pdo->exec("UPDATE T_PAGO_INTENTOS SET C_ESTADO = 'procesando', D_UPDATE = '{$pasado(30)}' WHERE ID = $i");
check('procesando reciente se mantiene', $publico($p['codigo'], "?intento=$i")['body']['pago']['intento']['estado'] === 'procesando');
espera('con un intento procesando no se abre otro 409', 409, $abrir($p['codigo']));
espera('con un intento procesando no se anula 409', 409, http('POST', "/pagos/{$p['id']}/anular", $tokenAlfa));
$pdo->exec("UPDATE T_PAGO_INTENTOS SET D_UPDATE = '{$pasado(300)}' WHERE ID = $i");
check('procesando por mas de dos minutos se trata como desconocido', $publico($p['codigo'], "?intento=$i")['body']['pago']['intento']['estado'] === 'desconocido' && (int) $fila($p['id'])['F_REVISAR'] === 1);

echo "\ncheckout en produccion\n";
espera('alfa pasa a produccion', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
$p = $nuevo(['concepto' => 'Cobro de produccion']);
espera('alfa vuelve a pruebas', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'pruebas']));
check('el cobro quedo en produccion', $p['ambiente'] === 'produccion' && $publico($p['codigo'])['body']['pago']['ambiente'] === 'produccion');
$antes = (int) $pdo->query('SELECT COUNT(*) FROM T_PAGO_INTENTOS')->fetchColumn();
$r = espera('el modo simulado no cobra en produccion 409', 409, $abrir($p['codigo'], 'culqi', $puertoSimulado));
check('el rechazo simulado no crea intentos', (int) $pdo->query('SELECT COUNT(*) FROM T_PAGO_INTENTOS')->fetchColumn() === $antes && str_contains($r['error'], 'simulado'), $r);
$i = espera('el modo real si cobra en produccion con su credencial', 201, $abrir($p['codigo']))['intento']['id'];
check('el intento usa la credencial de produccion', (int) $intentoFila($i)['ID_CREDENCIAL'] === (int) $pdo->query("SELECT ID FROM T_CREDENCIALES WHERE ID_EMPRESA = $idAlfa AND C_PASARELA = 'culqi' AND C_AMBIENTE = 'produccion'")->fetchColumn());
$r = espera('confirmar en produccion', 200, $confirmar($p['codigo'], $i, ['token' => 'tkn_test_aprobado']));
check('culqi recibio la llave live y el cobro quedo pagado en produccion', $r['pago']['estado'] === 'pagado' && $cargosDe($i)[0]['auth'] === "Bearer $skLive" && $fila($p['id'])['C_AMBIENTE'] === 'produccion');

echo "\ncheckout limites\n";
$ip = '10.77.0.1';
for ($n = 1; $n <= 120; $n++) {
    $r = http('GET', "/publico/pagos/{$p['codigo']}", ip: $ip);

    if ($r['code'] !== 200) {
        break;
    }
}
check('la consulta publica admite 120 por minuto', $n === 120 && $r['code'] === 200, $r['code']);
espera('la 121 da 429', 429, http('GET', "/publico/pagos/{$p['codigo']}", ip: $ip));
$ip = '10.77.0.2';
$codigos = [];
for ($n = 1; $n <= 21; $n++) {
    $codigos[] = http('POST', "/publico/pagos/{$p['codigo']}/intentos", datos: ['pasarela' => 'culqi', 'correo' => 'a@b.com'], ip: $ip)['code'];
}
check('crear intentos admite 20 por hora y la 21 da 429', array_slice($codigos, 0, 20) === array_fill(0, 20, 409) && $codigos[20] === 429, $codigos);
$ip = '10.77.0.3';
$codigos = [];
for ($n = 1; $n <= 31; $n++) {
    $codigos[] = http('POST', "/publico/pagos/{$p['codigo']}/intentos/1/confirmar", datos: [], ip: $ip)['code'];
}
check('confirmar admite 30 por hora y la 31 da 429', array_slice($codigos, 0, 30) === array_fill(0, 30, 422) && $codigos[30] === 429, $codigos);
