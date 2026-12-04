<?php

$skBueno = 'sk_test_bueno1234567890';
$skLive = 'sk_live_bueno1234567890';
$pkBueno = 'pk_test_abcdef123456';
$claveNiubiz = 'clave-niubiz-secreta-1';
$culqiPruebas = ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => $skBueno]];
$culqiProduccion = ['valores' => ['llave_publica' => 'pk_live_abcdef123456', 'llave_secreta' => $skLive]];
$niubizPruebas = ['valores' => ['merchant_id_pen' => '456879852', 'merchant_id_usd' => '456879853', 'usuario' => 'user@bueno.com', 'clave' => $claveNiubiz]];
$idBeta = $B['usuario']['empresa']['id'];
$slugAlfa = 'empresa-alfa';
$urlPublica = 'http://localhost:4200';
$crear = fn(string $token, array $extra = [], ?int $destino = null) => http('POST', '/pagos', $token, $extra + ['monto' => 15050, 'moneda' => 'PEN', 'concepto' => 'Pedido de prueba'], puertoDestino: $destino);
$fila = fn(int $id) => $pdo->query("SELECT * FROM T_PAGOS WHERE ID = $id")->fetch(PDO::FETCH_ASSOC);

espera('alfa conecta culqi', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $culqiPruebas));
espera('alfa conecta niubiz', 200, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, $niubizPruebas));
espera('alfa conecta culqi en produccion', 200, http('PUT', '/pasarelas/culqi/produccion', $tokenAlfa, $culqiProduccion));
espera('beta conecta culqi', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenBeta, $culqiPruebas));

echo "\ncobros crear\n";
espera('listar sin token 401', 401, http('GET', '/pagos'));
espera('crear sin token 401', 401, http('POST', '/pagos', null, ['monto' => 15050]));
espera('ver sin token 401', 401, http('GET', '/pagos/1'));
espera('resumen sin token 401', 401, http('GET', '/resumen'));
$invalidos = [
    'monto cero' => ['monto' => 0],
    'monto negativo' => ['monto' => -1],
    'monto decimal' => ['monto' => 150.5],
    'monto con punto' => ['monto' => '150.50'],
    'monto texto' => ['monto' => 'cien'],
    'monto como arreglo' => ['monto' => [15050]],
    'monto menor al rango' => ['monto' => 99],
    'monto mayor al rango' => ['monto' => 10000001],
    'moneda EUR' => ['moneda' => 'EUR'],
    'moneda como arreglo' => ['moneda' => ['PEN']],
    'concepto vacio' => ['concepto' => ''],
    'concepto como arreglo' => ['concepto' => ['x']],
    'concepto largo' => ['concepto' => str_repeat('c', 151)],
    'referencia larga' => ['referencia' => str_repeat('r', 61)],
    'nombre largo' => ['cliente_nombre' => str_repeat('n', 151)],
    'correo invalido' => ['cliente_correo' => 'sin-arroba'],
    'pasarelas como texto' => ['pasarelas' => 'culqi'],
    'pasarela inexistente' => ['pasarelas' => ['mercadopago']],
    'pasarela repetida con arreglo' => ['pasarelas' => [['culqi']]],
    'vigencia de 5 horas' => ['expira_horas' => 5],
    'vigencia como texto' => ['expira_horas' => '24'],
];
foreach ($invalidos as $nombre => $cambio) {
    espera("crear $nombre 422", 422, $crear($tokenAlfa, $cambio));
}
foreach (['sin monto' => 'monto', 'sin moneda' => 'moneda', 'sin concepto' => 'concepto'] as $nombre => $campo) {
    $cuerpo = ['monto' => 15050, 'moneda' => 'PEN', 'concepto' => 'Pedido'];
    unset($cuerpo[$campo]);
    espera("crear $nombre 422", 422, http('POST', '/pagos', $tokenAlfa, $cuerpo));
}
check('lo invalido no crea cobros', (int) $pdo->query('SELECT COUNT(*) FROM T_PAGOS')->fetchColumn() === 0);
$gamma = registrar('Empresa Gamma', 'gamma@correo.com');
espera('sin pasarela conectada 422', 422, $crear($gamma['token']));
$r = espera('solo culqi y monto bajo el minimo 422', 422, $crear($tokenAlfa, ['monto' => 500, 'pasarelas' => ['culqi']]));
check('el mensaje dice el minimo de culqi', str_contains($r['error'], 'S/ 6.00'), $r);
espera('culqi en dolares bajo su minimo 422', 422, $crear($tokenAlfa, ['monto' => 299, 'moneda' => 'USD', 'pasarelas' => ['culqi']]));
espera('beta no tiene niubiz 422', 422, $crear($tokenBeta, ['pasarelas' => ['niubiz']]));
espera('el minimo de niubiz alcanza con 100', 201, $crear($tokenAlfa, ['monto' => 500]));
espera('culqi acepta dolares desde 300', 201, $crear($tokenAlfa, ['monto' => 300, 'moneda' => 'USD', 'pasarelas' => ['culqi']]));

$pdo->exec('DELETE FROM T_PAGO_INTENTOS');
$pdo->exec('DELETE FROM T_PAGOS');
$r = espera('crear cobro 201', 201, $crear($tokenAlfa, ['referencia' => '1001', 'concepto' => 'Pedido 1001', 'cliente_nombre' => 'Luis Perez', 'cliente_correo' => 'LUIS@correo.com', 'expira_horas' => 24, 'estado' => 'pagado', 'ambiente' => 'produccion', 'id' => 5, 'codigo' => 'a']));
$pago = $r['pago'];
$claves = ['id', 'codigo', 'concepto', 'referencia', 'cliente_nombre', 'monto', 'moneda', 'estado', 'pasarela', 'ambiente', 'revisar', 'vencido', 'creado_en', 'pagado_en', 'url', 'cliente_correo', 'pasarelas', 'revisar_motivo', 'expira_en', 'anulado_en', 'intentos', 'devoluciones'];
check('el detalle tiene la forma del contrato', array_keys($pago) === $claves, array_keys($pago));
check('cobro pendiente con el monto en centimos', $pago['estado'] === 'pendiente' && $pago['monto'] === 15050 && $pago['moneda'] === 'PEN' && $pago['ambiente'] === 'pruebas' && $pago['pasarela'] === null && $pago['revisar'] === false && $pago['vencido'] === false && $pago['pagado_en'] === null, $pago);
check('el codigo son 24 hex y la url lo lleva con el slug', preg_match('/^[a-f0-9]{24}$/', $pago['codigo']) === 1 && $pago['url'] === "$urlPublica/pagar/$slugAlfa/{$pago['codigo']}", $pago);
check('el cliente y la vigencia se guardan', $pago['cliente_correo'] === 'luis@correo.com' && $pago['cliente_nombre'] === 'Luis Perez' && $pago['referencia'] === '1001' && $pago['pasarelas'] === null && strtotime($pago['expira_en']) > time() + 86000 && strtotime($pago['expira_en']) < time() + 86800, $pago);
check('sin intentos ni devoluciones', $pago['intentos'] === [] && $pago['devoluciones'] === [] && $pago['revisar_motivo'] === null && $pago['anulado_en'] === null);
check('el servidor ignora estado, ambiente, id y codigo del cuerpo', $pago['id'] !== 5 && $pago['codigo'] !== 'a' && $fila($pago['id'])['C_ESTADO'] === 'pendiente' && $fila($pago['id'])['C_AMBIENTE'] === 'pruebas');
$idPago = $pago['id'];
espera('referencia repetida 409', 409, $crear($tokenAlfa, ['referencia' => '1001']));
espera('la misma referencia en otra empresa 201', 201, $crear($tokenBeta, ['referencia' => '1001']));
$r = espera('el operador crea con monto como texto de digitos', 201, $crear($tokenOperador, ['monto' => '20000', 'moneda' => 'USD', 'pasarelas' => ['culqi', 'culqi']]));
check('queda como USD y solo con culqi', $r['pago']['monto'] === 20000 && $r['pago']['moneda'] === 'USD' && $r['pago']['pasarelas'] === ['culqi'] && $r['pago']['expira_en'] === null, $r);
$idUsd = $r['pago']['id'];
check('el operador queda como autor', (int) $fila($idUsd)['ID_USUARIO'] === (int) $login['usuario']['id']);

echo "\ncobros por ambiente\n";
espera('alfa pasa a produccion', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
$r = espera('crear en produccion 201', 201, $crear($tokenAlfa, ['concepto' => 'Cobro real']));
$idProd = $r['pago']['id'];
check('el cobro copia el ambiente de la empresa', $r['pago']['ambiente'] === 'produccion' && $fila($idProd)['C_AMBIENTE'] === 'produccion', $r);
espera('alfa vuelve a pruebas', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'pruebas']));
check('el cobro de produccion conserva su ambiente', $fila($idProd)['C_AMBIENTE'] === 'produccion' && $fila($idPago)['C_AMBIENTE'] === 'pruebas');

echo "\ncobros listar y ver\n";
$r = espera('lista 200', 200, http('GET', '/pagos', $tokenAlfa));
check('la lista trae lo de alfa de nuevo a antiguo', array_column($r['pagos'], 'id') === [$idProd, $idUsd, $idPago], $r);
check('cada fila tiene la forma de PagoLista', array_keys($r['pagos'][0]) === array_slice($claves, 0, 14), array_keys($r['pagos'][0]));
check('beta ve solo lo suyo', count(http('GET', '/pagos', $tokenBeta)['body']['pagos']) === 1);
check('el operador ve los de su empresa', count(http('GET', '/pagos', $tokenOperador)['body']['pagos']) === 3);
$ids = fn(string $q) => array_column(espera("lista $q", 200, http('GET', "/pagos?$q", $tokenAlfa))['pagos'], 'id');
check('filtro por ambiente', $ids('ambiente=produccion') === [$idProd] && $ids('ambiente=pruebas') === [$idUsd, $idPago]);
check('filtro por estado', $ids('estado=pendiente') === [$idProd, $idUsd, $idPago] && $ids('estado=pagado') === []);
check('filtro por pasarela', $ids('pasarela=culqi') === []);
check('busqueda por concepto, referencia, correo, nombre y codigo', $ids('buscar=Pedido%201001') === [$idPago] && $ids('buscar=1001') === [$idPago] && $ids('buscar=luis@') === [$idPago] && $ids('buscar=Perez') === [$idPago] && $ids('buscar=' . substr($pago['codigo'], 0, 8)) === [$idPago]);
check('la busqueda trata el porcentaje como texto', $ids('buscar=%25') === []);
check('limite y antes_de paginan', $ids('limit=2') === [$idProd, $idUsd] && $ids("limit=2&antes_de=$idUsd") === [$idPago] && $ids("antes_de=$idPago") === []);
check('rango de fechas', $ids('desde=' . date('Y-m-d') . '&hasta=' . date('Y-m-d')) === [$idProd, $idUsd, $idPago] && $ids('hasta=2000-01-01') === [] && $ids('desde=2999-01-01') === []);
foreach (['estado=raro', 'ambiente=raro', 'desde=ayer', 'hasta=2026-13-45', 'estado[]=pagado', 'buscar[]=x'] as $q) {
    espera("lista con $q 422", 422, http('GET', "/pagos?$q", $tokenAlfa));
}
$r = espera('ver detalle 200', 200, http('GET', "/pagos/$idPago", $tokenAlfa));
check('el detalle coincide con el creado', $r['pago'] === $pago, $r);
espera('el operador ve el detalle', 200, http('GET', "/pagos/$idPago", $tokenOperador));
espera('ver un id inexistente 404', 404, http('GET', '/pagos/999999', $tokenAlfa));
check('un id que no es numero no existe', in_array(http('GET', '/pagos/abc', $tokenAlfa)['code'], [404, 405], true));

echo "\ncobros anular y revisar\n";
$r = espera('crear para anular', 201, $crear($tokenAlfa, ['referencia' => 'anular-1']));
$idAnular = $r['pago']['id'];
$r = espera('el operador anula 200', 200, http('POST', "/pagos/$idAnular/anular", $tokenOperador));
check('queda anulado con su fecha', $r['pago']['estado'] === 'anulado' && $r['pago']['anulado_en'] !== null && $r['pago']['vencido'] === false, $r);
espera('anular dos veces 409', 409, http('POST', "/pagos/$idAnular/anular", $tokenAlfa));
$pdo->exec("UPDATE T_PAGOS SET C_ESTADO = 'pagado' WHERE ID = $idUsd");
espera('un cobro pagado no se anula 409', 409, http('POST', "/pagos/$idUsd/anular", $tokenAlfa));
$pdo->exec("UPDATE T_PAGOS SET C_ESTADO = 'fallido' WHERE ID = $idProd");
espera('un cobro fallido se anula', 200, http('POST', "/pagos/$idProd/anular", $tokenAlfa));
espera('anular un id inexistente 404', 404, http('POST', '/pagos/999999/anular', $tokenAlfa));
$pdo->exec("UPDATE T_PAGOS SET F_REVISAR = 1, C_REVISAR_MOTIVO = 'Prueba' WHERE ID = $idPago");
check('la lista marca el cobro por revisar', http('GET', "/pagos/$idPago", $tokenAlfa)['body']['pago']['revisar'] === true);
espera('el operador no marca revisado 403', 403, http('POST', "/pagos/$idPago/revisado", $tokenOperador));
$r = espera('el admin marca revisado 200', 200, http('POST', "/pagos/$idPago/revisado", $tokenAlfa));
check('se limpia la marca y el motivo', $r['pago']['revisar'] === false && $r['pago']['revisar_motivo'] === null, $r);
espera('marcar revisado otra vez es inocuo', 200, http('POST', "/pagos/$idPago/revisado", $tokenAlfa));

echo "\ncobros aislamiento entre empresas\n";
espera('beta no ve un cobro de alfa 404', 404, http('GET', "/pagos/$idPago", $tokenBeta));
espera('beta no anula un cobro de alfa 404', 404, http('POST', "/pagos/$idPago/anular", $tokenBeta));
espera('beta no marca revisado un cobro de alfa 404', 404, http('POST', "/pagos/$idPago/revisado", $tokenBeta));
check('el cobro de alfa sigue igual', $fila($idPago)['C_ESTADO'] === 'pendiente' && $fila($idPago)['D_ANULADO'] === null);
check('la busqueda de beta no encuentra lo de alfa', http('GET', '/pagos?buscar=Pedido%201001', $tokenBeta)['body']['pagos'] === []);

echo "\ncobros auditoria\n";
$acciones = $pdo->query("SELECT C_ACCION, COUNT(*) FROM T_AUDITORIA WHERE C_ACCION LIKE 'pago_%' GROUP BY C_ACCION")->fetchAll(PDO::FETCH_KEY_PAIR);
check('crear, anular y revisar quedan auditados', isset($acciones['pago_creado'], $acciones['pago_anulado'], $acciones['pago_revisado']) && (int) $acciones['pago_revisado'] === 1, $acciones);
