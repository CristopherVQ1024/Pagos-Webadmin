<?php

echo "\nresumen\n";
$delta = registrar('Empresa Delta', 'delta@correo.com');
$tokenDelta = $delta['token'];
espera('delta conecta culqi', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenDelta, $culqiPruebas));
espera('delta conecta niubiz', 200, http('PUT', '/pasarelas/niubiz/pruebas', $tokenDelta, $niubizPruebas));
$r = espera('resumen vacio 200', 200, http('GET', '/resumen', $tokenDelta));
check('sin cobros todo en cero y con la forma del contrato', array_keys($r['resumen']) === ['cobrado', 'por_estado', 'por_pasarela', 'revisar', 'ultimos'] && $r['resumen']['cobrado'] === ['PEN' => 0, 'USD' => 0] && array_keys($r['resumen']['por_estado']) === ['pendiente', 'pagado', 'fallido', 'anulado'] && $r['resumen']['por_estado']['pagado'] === ['cantidad' => 0, 'PEN' => 0, 'USD' => 0] && $r['resumen']['por_pasarela'] === [] && $r['resumen']['revisar'] === 0 && $r['resumen']['ultimos'] === [], $r);

$nuevo = fn(int $monto, string $moneda) => $crear($tokenDelta, ['monto' => $monto, 'moneda' => $moneda])['body']['pago']['id'];
$a = $nuevo(10000, 'PEN');
$b = $nuevo(2000, 'PEN');
$c = $nuevo(5000, 'USD');
$d = $nuevo(700, 'PEN');
$e = $nuevo(4500, 'PEN');
$f = $nuevo(3000, 'USD');
espera('anula uno', 200, http('POST', "/pagos/$d/anular", $tokenDelta));
$pdo->exec("UPDATE T_PAGOS SET C_ESTADO = 'pagado', C_PASARELA = 'culqi' WHERE ID IN ($b, $c)");
$pdo->exec("UPDATE T_PAGOS SET C_ESTADO = 'pagado', C_PASARELA = 'niubiz' WHERE ID = $e");
$pdo->exec("UPDATE T_PAGOS SET C_ESTADO = 'fallido', F_REVISAR = 1 WHERE ID = $f");

$r = espera('resumen con cobros', 200, http('GET', '/resumen', $tokenDelta));
$s = $r['resumen'];
check('cobrado suma solo lo pagado por moneda', $s['cobrado'] === ['PEN' => 6500, 'USD' => 5000], $s['cobrado']);
check('por estado trae cantidad y montos', $s['por_estado']['pendiente'] === ['cantidad' => 1, 'PEN' => 10000, 'USD' => 0] && $s['por_estado']['pagado'] === ['cantidad' => 3, 'PEN' => 6500, 'USD' => 5000] && $s['por_estado']['fallido'] === ['cantidad' => 1, 'PEN' => 0, 'USD' => 3000] && $s['por_estado']['anulado'] === ['cantidad' => 1, 'PEN' => 700, 'USD' => 0], $s['por_estado']);
check('por pasarela cuenta lo pagado', $s['por_pasarela'] === [['pasarela' => 'culqi', 'cantidad' => 2, 'PEN' => 2000, 'USD' => 5000], ['pasarela' => 'niubiz', 'cantidad' => 1, 'PEN' => 4500, 'USD' => 0]], $s['por_pasarela']);
check('cuenta los cobros por revisar', $s['revisar'] === 1, $s['revisar']);
check('los ultimos son cinco y de nuevo a antiguo', array_column($s['ultimos'], 'id') === [$f, $e, $d, $c, $b] && array_keys($s['ultimos'][0]) === ['id', 'codigo', 'concepto', 'referencia', 'cliente_nombre', 'monto', 'moneda', 'estado', 'pasarela', 'ambiente', 'revisar', 'vencido', 'creado_en', 'pagado_en'], array_column($s['ultimos'], 'id'));
$r = espera('resumen en produccion 200', 200, http('GET', '/resumen?ambiente=produccion', $tokenDelta));
check('produccion no mezcla lo de pruebas', $r['resumen']['cobrado'] === ['PEN' => 0, 'USD' => 0] && $r['resumen']['ultimos'] === [], $r);
$r = espera('resumen con rango futuro', 200, http('GET', '/resumen?desde=2999-01-01', $tokenDelta));
check('el rango deja fuera todo', $r['resumen']['por_estado']['pagado']['cantidad'] === 0 && $r['resumen']['revisar'] === 0, $r);
$r = espera('resumen con el dia de hoy', 200, http('GET', '/resumen?desde=' . date('Y-m-d') . '&hasta=' . date('Y-m-d'), $tokenDelta));
check('el rango de hoy trae todo', $r['resumen']['por_estado']['pagado']['cantidad'] === 3, $r);
espera('resumen con ambiente raro 422', 422, http('GET', '/resumen?ambiente=otro', $tokenDelta));
espera('resumen con fecha rara 422', 422, http('GET', '/resumen?desde=ayer', $tokenDelta));
$r = espera('el operador de otra empresa ve su propio resumen', 200, http('GET', '/resumen', $tokenOperador));
check('alfa no mezcla los cobros de delta', $r['resumen']['cobrado'] === ['PEN' => 0, 'USD' => 20000] && $r['resumen']['por_estado']['anulado']['cantidad'] === 1, $r);
