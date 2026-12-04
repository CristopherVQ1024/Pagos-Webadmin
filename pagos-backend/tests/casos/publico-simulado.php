<?php

echo "\ncheckout simulado\n";
$llamadasFalsas = fn() => count($estadoFalso('culqi')['llamadas']) + count($estadoFalso('niubiz')['llamadas']);
$antes = $llamadasFalsas();
$sim = fn(array $extra = []) => $nuevo($extra, $puertoSimulado);
$abrirSim = fn(array $p, string $pasarela = 'culqi') => $abrir($p['codigo'], $pasarela, $puertoSimulado);
$confirmarSim = fn(array $p, int $i, array $datos) => $confirmar($p['codigo'], $i, $datos, $puertoSimulado);

$p = $sim(['concepto' => 'Pedido simulado']);
check('el modo simulado se informa al cliente', $publico($p['codigo'], '', $puertoSimulado)['body']['pago']['modo'] === 'simulado');
$r = espera('intento simulado de culqi 201', 201, $abrirSim($p));
$i = $r['intento']['id'];
check('el checkout simulado no usa llaves ni scripts', $r['checkout'] === ['simulado' => true, 'pasarela' => 'culqi', 'flujo' => 'token', 'monto' => 15050, 'moneda' => 'PEN', 'url_retorno' => "http://127.0.0.1:$puertoSimulado/publico/pagos/{$p['codigo']}/intentos/$i/retorno"], $r['checkout']);
$r = espera('aprobar simulado 200', 200, $confirmarSim($p, $i, ['token' => 'sim_aprobar']));
check('el cobro queda pagado con referencia simulada', $r['pago']['estado'] === 'pagado' && $r['intento']['estado'] === 'aprobado' && $intentoFila($i)['C_REFERENCIA_PASARELA'] === "sim_$i" && $fila($p['id'])['C_PASARELA'] === 'culqi', $r);

$p = $sim();
$i = $abrirSim($p)['body']['intento']['id'];
$r = espera('rechazar simulado 200', 200, $confirmarSim($p, $i, ['token' => 'sim_rechazar']));
check('el rechazo simulado deja el cobro fallido', $r['intento']['estado'] === 'rechazado' && $r['intento']['mensaje'] === 'Tarjeta rechazada (simulado)' && $r['pago']['estado'] === 'fallido', $r);
$i = $abrirSim($p)['body']['intento']['id'];
$r = espera('cualquier otro valor se rechaza', 200, $confirmarSim($p, $i, ['token' => 'otra-cosa']));
check('el token desconocido es un rechazo', $r['intento']['estado'] === 'rechazado');

$p = $sim();
$i = $abrirSim($p)['body']['intento']['id'];
$r = espera('3ds simulado pide una accion 200', 200, $confirmarSim($p, $i, ['token' => 'sim_3ds']));
check('el intento vuelve a iniciado con la accion y el cobro sigue pendiente', $r['intento'] === ['id' => $i, 'pasarela' => 'culqi', 'estado' => 'iniciado', 'mensaje' => 'Tu banco necesita validar el pago (simulado)', 'accion' => ['tipo' => '3ds_simulado']] && $r['pago']['estado'] === 'pendiente', $r);
$r = $publico($p['codigo'], "?intento=$i", $puertoSimulado)['body']['pago'];
check('la consulta tambien trae la accion', $r['intento']['accion'] === ['tipo' => '3ds_simulado'], $r['intento']);
$r = espera('completar la autenticacion 200', 200, $confirmarSim($p, $i, ['token' => 'sim_3ds', 'autenticacion' => ['simulada' => true]]));
check('con la autenticacion el cobro se aprueba', $r['intento']['estado'] === 'aprobado' && $r['intento']['accion'] === null && $r['pago']['estado'] === 'pagado' && $fila($p['id'])['C_ESTADO'] === 'pagado', $r);

$p = $sim();
$i = $abrirSim($p)['body']['intento']['id'];
$r = espera('error simulado 200', 200, $confirmarSim($p, $i, ['token' => 'sim_error']));
check('el error no cobra y deja reintentar', $r['intento']['estado'] === 'error' && $r['pago']['estado'] === 'pendiente' && (int) $fila($p['id'])['F_REVISAR'] === 0, $r);
espera('tras el error se abre otro intento', 201, $abrirSim($p));

$p = $sim();
$i = $abrirSim($p)['body']['intento']['id'];
$r = espera('sin respuesta simulado 200', 200, $confirmarSim($p, $i, ['token' => 'sim_sin_respuesta']));
check('sin respuesta queda desconocido y por revisar', $r['intento']['estado'] === 'desconocido' && (int) $fila($p['id'])['F_REVISAR'] === 1, $r);
espera('sin respuesta bloquea los intentos nuevos 409', 409, $abrirSim($p));

$p = $sim();
$r = espera('intento simulado de niubiz 201', 201, $abrirSim($p, 'niubiz'));
$i = $r['intento']['id'];
check('el checkout simulado de niubiz es por retorno', $r['intento']['flujo'] === 'retorno' && $r['checkout']['simulado'] === true && $r['checkout']['flujo'] === 'retorno' && $r['checkout']['pasarela'] === 'niubiz', $r);
$r = formulario("/publico/pagos/{$p['codigo']}/intentos/$i/retorno", ['token' => 'sim_aprobar'], 'POST', ipNueva(), $puertoSimulado);
check('el retorno simulado por formulario da 303 y paga', $r['code'] === 303 && $r['location'] === "$urlPublica/pagar/$slugAlfa/{$p['codigo']}?intento=$i" && $fila($p['id'])['C_ESTADO'] === 'pagado' && $fila($p['id'])['C_PASARELA'] === 'niubiz', $r);
check('el modo simulado no llamo a ninguna pasarela', $llamadasFalsas() === $antes);
