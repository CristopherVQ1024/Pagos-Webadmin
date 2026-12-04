<?php

$skBueno = 'sk_test_bueno1234567890';
$skMalo = 'sk_test_malo1234567890';
$skCaida = 'sk_test_caida1234567890';
$skLive = 'sk_live_bueno1234567890';
$pkBueno = 'pk_test_abcdef123456';
$pkNueva = 'pk_test_zzzzzz999999';
$claveNiubiz = 'clave-niubiz-secreta-1';
array_push($secretos, $skBueno, $skMalo, $skCaida, $skLive, $claveNiubiz);

$estadoDe = function (string $pasarela) use ($tmp): array {
    $archivo = "$tmp/estado-$pasarela.json";

    return is_file($archivo) ? json_decode(file_get_contents($archivo), true) : ['llamadas' => []];
};
$llamadas = fn(string $pasarela) => count($estadoDe($pasarela)['llamadas']);
$fila = fn(int $empresa, string $pasarela, string $ambiente) => $pdo->query("SELECT * FROM T_CREDENCIALES WHERE ID_EMPRESA = $empresa AND C_PASARELA = '$pasarela' AND C_AMBIENTE = '$ambiente'")->fetch(PDO::FETCH_ASSOC);
$culqiPruebas = ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => $skBueno]];
$niubizPruebas = ['valores' => ['merchant_id_pen' => '456879852', 'merchant_id_usd' => '456879853', 'usuario' => 'user@bueno.com', 'clave' => $claveNiubiz]];
$idBeta = $B['usuario']['empresa']['id'];
// las pruebas de empresa dejan una credencial de relleno
$pdo->exec('DELETE FROM T_CREDENCIALES');

echo "\nlistado\n";
espera('listar sin token 401', 401, http('GET', '/pasarelas'));
$r = espera('operador lista las pasarelas', 200, http('GET', '/pasarelas', $tokenOperador));
check('modo real y las tres pasarelas', $r['modo'] === 'real' && array_column($r['pasarelas'], 'id') === ['culqi', 'niubiz', 'paypal'], $r);
check('cada pasarela trae la forma del contrato', array_keys($r['pasarelas'][0]) === ['id', 'nombre', 'flujo', 'capacidades', 'campos', 'guia', 'conexiones'] && array_keys($r['pasarelas'][0]['conexiones']) === ['pruebas', 'produccion'] && $r['pasarelas'][0]['conexiones']['pruebas'] === null && $r['pasarelas'][0]['conexiones']['produccion'] === null, $r['pasarelas'][0]);
check('culqi y niubiz declaran su flujo y capacidades', $r['pasarelas'][0]['flujo'] === 'token' && $r['pasarelas'][1]['flujo'] === 'retorno' && $r['pasarelas'][0]['capacidades']['webhook'] === true && $r['pasarelas'][1]['capacidades']['webhook'] === false, $r['pasarelas']);
check('los campos secretos van marcados y sin valor', array_column($r['pasarelas'][0]['campos'], 'secreto', 'clave') === ['llave_publica' => false, 'llave_secreta' => true] && !str_contains(json_encode($r), 'valor'), $r['pasarelas'][0]['campos']);

echo "\npermisos y rutas\n";
espera('operador no conecta 403', 403, http('PUT', '/pasarelas/culqi/pruebas', $tokenOperador, $culqiPruebas));
espera('operador no valida 403', 403, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenOperador));
espera('operador no activa 403', 403, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenOperador, ['activa' => false]));
espera('operador no desconecta 403', 403, http('DELETE', '/pasarelas/culqi/pruebas', $tokenOperador));
espera('conectar sin token 401', 401, http('PUT', '/pasarelas/culqi/pruebas', null, $culqiPruebas));
check('ambiente fuera de la ruta no existe', in_array(http('PUT', '/pasarelas/culqi/otro', $tokenAlfa, $culqiPruebas)['code'], [404, 405], true));
espera('pasarela desconocida 404', 404, http('PUT', '/pasarelas/mercadopago/pruebas', $tokenAlfa, $culqiPruebas));
espera('validar una pasarela sin conexion 404', 404, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenAlfa));
espera('activar una pasarela sin conexion 404', 404, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenAlfa, ['activa' => true]));
espera('desconectar una pasarela sin conexion 404', 404, http('DELETE', '/pasarelas/culqi/pruebas', $tokenAlfa));

echo "\nculqi rechazos\n";
$antes = $llamadas('culqi');
foreach (['sin valores' => [], 'valores como texto' => ['valores' => 'x'], 'sin secreta' => ['valores' => ['llave_publica' => $pkBueno]], 'sin publica' => ['valores' => ['llave_secreta' => $skBueno]], 'secreta con formato roto' => ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => 'sk_test_x']], 'secreta como arreglo' => ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => [$skBueno]]], 'valor demasiado largo' => ['valores' => ['llave_publica' => str_repeat('a', 501), 'llave_secreta' => $skBueno]], 'pk_live en pruebas' => ['valores' => ['llave_publica' => 'pk_live_abcdef123456', 'llave_secreta' => $skBueno]], 'sk_live en pruebas' => ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => $skLive]]] as $nombre => $cuerpo) {
    espera("culqi $nombre 422", 422, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $cuerpo));
}
check('el formato roto no llega a culqi', $llamadas('culqi') === $antes);
$r = espera('culqi con sk invalida 422', 422, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => $skMalo]]));
check('el motivo del 422 viene en el mensaje y sin la llave', is_string($r['error'] ?? null) && !str_contains(json_encode($r), $skMalo), $r);
espera('culqi caido 502', 502, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, ['valores' => ['llave_publica' => $pkBueno, 'llave_secreta' => $skCaida]]));
check('nada se guardo en ninguno de los dos casos', $fila($idAlfa, 'culqi', 'pruebas') === false);
$r = espera('la lista sigue sin conexion', 200, http('GET', '/pasarelas', $tokenAlfa));
check('culqi sigue sin conectar', $r['pasarelas'][0]['conexiones']['pruebas'] === null, $r);

echo "\nculqi conexion\n";
$r = espera('culqi con llaves validas 200', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $culqiPruebas));
$conexion = $r['conexion'] ?? [];
check('la conexion trae la forma del contrato', array_keys($conexion) === ['activa', 'validacion', 'validacion_detalle', 'validada_en', 'publico', 'pistas', 'webhook_url', 'monedas', 'actualizada_en'], $conexion);
check('conexion valida y activa con la llave publica y una pista', $conexion['activa'] === true && $conexion['validacion'] === 'valida' && $conexion['validacion_detalle'] === null && $conexion['publico'] === ['llave_publica' => $pkBueno] && $conexion['monedas'] === ['PEN', 'USD'] && is_string($conexion['validada_en']), $conexion);
check('la pista no deja ver la llave entera', $conexion['pistas'] === ['llave_secreta' => 'sk_test_••••7890'], $conexion['pistas']);
$guardada = $fila($idAlfa, 'culqi', 'pruebas');
check('el secreto queda cifrado con v1 y sin texto plano', str_starts_with($guardada['C_SECRETO'], 'v1:') && !str_contains($guardada['C_SECRETO'], 'sk_test') && !str_contains($guardada['C_SECRETO'], $skBueno), $guardada['C_SECRETO']);
check('lo publico y las pistas no llevan la secreta', !str_contains($guardada['C_PUBLICO'] . $guardada['C_PISTAS'], $skBueno) && (int) $guardada['F_ACTIVA'] === 1 && $guardada['C_VALIDACION'] === 'valida');
check('el webhook usa la clave de la fila', $conexion['webhook_url'] === "http://127.0.0.1:$puerto/webhooks/culqi/{$guardada['C_WEBHOOK_CLAVE']}" && strlen($guardada['C_WEBHOOK_CLAVE']) === 32, $conexion['webhook_url']);
$ultima = end($estadoDe('culqi')['llamadas']);
check('culqi recibio la secreta como Bearer en events', $ultima['path'] === '/events' && $ultima['auth'] === "Bearer $skBueno", $ultima);
$r = espera('la lista trae la conexion', 200, http('GET', '/pasarelas', $tokenOperador));
check('el operador la ve sin secretos', $r['pasarelas'][0]['conexiones']['pruebas']['pistas'] === ['llave_secreta' => 'sk_test_••••7890'] && $r['pasarelas'][0]['conexiones']['produccion'] === null, $r);

echo "\nculqi actualizar y validar\n";
$r = espera('actualizar solo la llave publica 200', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, ['valores' => ['llave_publica' => $pkNueva]]));
check('cambia la publica y la secreta se conserva', $r['conexion']['publico'] === ['llave_publica' => $pkNueva] && $r['conexion']['pistas'] === ['llave_secreta' => 'sk_test_••••7890'], $r);
$ultima = end($estadoDe('culqi')['llamadas']);
check('se revalido con la secreta guardada', $ultima['auth'] === "Bearer $skBueno", $ultima);
$despues = $fila($idAlfa, 'culqi', 'pruebas');
check('sigue habiendo una sola fila con su misma clave de webhook', $despues['ID'] === $guardada['ID'] && $despues['C_WEBHOOK_CLAVE'] === $guardada['C_WEBHOOK_CLAVE'] && str_starts_with($despues['C_SECRETO'], 'v1:'));
espera('actualizar con una publica de produccion 422', 422, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, ['valores' => ['llave_publica' => 'pk_live_abcdef123456']]));
check('el rechazo no cambio lo guardado', $fila($idAlfa, 'culqi', 'pruebas')['C_PUBLICO'] === $despues['C_PUBLICO']);
$r = espera('revalidar 200', 200, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenAlfa));
check('revalidar deja la conexion valida', $r['conexion']['validacion'] === 'valida' && $r['conexion']['validacion_detalle'] === null, $r);
$pdo->exec("UPDATE T_CREDENCIALES SET C_VALIDACION = 'invalida' WHERE ID = {$guardada['ID']}");
espera('activar una conexion invalida 422', 422, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenAlfa, ['activa' => true]));
espera('revalidar la repone', 200, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenAlfa));
espera('activa como texto 422', 422, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenAlfa, ['activa' => 'si']));
espera('activa ausente 422', 422, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenAlfa, []));
$r = espera('desactivar 200', 200, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenAlfa, ['activa' => false]));
check('queda inactiva', $r['conexion']['activa'] === false && (int) $fila($idAlfa, 'culqi', 'pruebas')['F_ACTIVA'] === 0, $r);
$r = espera('activar 200', 200, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenAlfa, ['activa' => true]));
check('queda activa', $r['conexion']['activa'] === true, $r);
$pdo->exec("UPDATE T_CREDENCIALES SET C_SECRETO = 'v1:corrupto' WHERE ID = {$guardada['ID']}");
espera('un secreto ilegible da 500 sin detalles', 500, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenAlfa));
$r = espera('reconectar con secreto ilegible pide la secreta de nuevo', 422, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, ['valores' => ['llave_publica' => $pkBueno]]));
espera('reconectar con la secreta repara la conexion', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $culqiPruebas));

echo "\nculqi produccion\n";
$r = espera('culqi produccion 200', 200, http('PUT', '/pasarelas/culqi/produccion', $tokenAlfa, ['valores' => ['llave_publica' => 'pk_live_abcdef123456', 'llave_secreta' => $skLive]]));
check('produccion con sus pistas', $r['conexion']['pistas'] === ['llave_secreta' => 'sk_live_••••7890'], $r);
espera('produccion rechaza llaves de pruebas 422', 422, http('PUT', '/pasarelas/culqi/produccion', $tokenAlfa, $culqiPruebas));
espera('con una conexion de produccion se puede cambiar el ambiente', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
espera('y volver a pruebas', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'pruebas']));

echo "\nniubiz\n";
$antes = $llamadas('niubiz');
foreach (['comercio de 8 digitos' => ['merchant_id_pen' => '45687985'], 'comercio con letras' => ['merchant_id_usd' => '45687985x'], 'sin usuario' => ['usuario' => ''], 'usuario con espacios' => ['usuario' => 'user bueno'], 'sin clave' => ['clave' => '']] as $nombre => $cambio) {
    espera("niubiz $nombre 422", 422, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => $cambio + $niubizPruebas['valores']]));
}
check('el formato roto no llega a niubiz', $llamadas('niubiz') === $antes);
$r = espera('niubiz con usuario malo 422', 422, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => ['usuario' => 'user@malo.com'] + $niubizPruebas['valores']]));
check('el mensaje no repite la clave', !str_contains(json_encode($r), $claveNiubiz), $r);
espera('niubiz con la clave mala 422', 422, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => ['clave' => 'otra-clave'] + $niubizPruebas['valores']]));
espera('niubiz con un comercio que no existe 422', 422, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => ['merchant_id_pen' => '123456780'] + $niubizPruebas['valores']]));
espera('niubiz con la seguridad caida 502', 502, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => ['usuario' => 'user@caida.com'] + $niubizPruebas['valores']]));
check('niubiz no guardo nada', $fila($idAlfa, 'niubiz', 'pruebas') === false);
$r = espera('niubiz con datos buenos 200', 200, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, $niubizPruebas));
check('niubiz cobra en soles y dolares', $r['conexion']['monedas'] === ['PEN', 'USD'] && $r['conexion']['activa'] === true && $r['conexion']['validacion'] === 'valida', $r);
check('niubiz no tiene webhook y su pista solo muestra el final', $r['conexion']['webhook_url'] === null && $r['conexion']['pistas'] === ['clave' => '••••-1'], $r['conexion']);
check('el publico guarda comercios y usuario pero no la clave', $r['conexion']['publico'] == ['merchant_id_pen' => '456879852', 'merchant_id_usd' => '456879853', 'usuario' => 'user@bueno.com'], $r['conexion']['publico']);
$guardadaNiubiz = $fila($idAlfa, 'niubiz', 'pruebas');
check('la clave de niubiz queda cifrada', str_starts_with($guardadaNiubiz['C_SECRETO'], 'v1:') && !str_contains($guardadaNiubiz['C_SECRETO'] . $guardadaNiubiz['C_PUBLICO'] . $guardadaNiubiz['C_PISTAS'], $claveNiubiz));
$sesiones = array_filter($estadoDe('niubiz')['llamadas'], fn($l) => str_contains($l['path'], '/token/session/'));
check('niubiz recibio una sesion por comercio con su token', count($sesiones) >= 2 && count(array_unique(array_column($sesiones, 'auth'))) === count($sesiones));
$r = espera('quitar los dolares conserva la clave', 200, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => ['merchant_id_usd' => '']]));
check('queda solo en soles', $r['conexion']['monedas'] === ['PEN'] && !isset($r['conexion']['publico']['merchant_id_usd']), $r);

echo "\naislamiento entre empresas\n";
$r = espera('beta lista', 200, http('GET', '/pasarelas', $tokenBeta));
check('beta no ve las conexiones de alfa', $r['pasarelas'][0]['conexiones'] === ['pruebas' => null, 'produccion' => null] && $r['pasarelas'][1]['conexiones'] === ['pruebas' => null, 'produccion' => null], $r);
espera('beta no valida la conexion de alfa 404', 404, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenBeta));
espera('beta no activa la de alfa 404', 404, http('PUT', '/pasarelas/culqi/pruebas/activa', $tokenBeta, ['activa' => false]));
espera('beta no desconecta la de alfa 404', 404, http('DELETE', '/pasarelas/culqi/pruebas', $tokenBeta));
espera('beta conecta lo suyo', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenBeta, $culqiPruebas));
check('cada empresa tiene su fila y su clave de webhook', $fila($idBeta, 'culqi', 'pruebas')['C_WEBHOOK_CLAVE'] !== $fila($idAlfa, 'culqi', 'pruebas')['C_WEBHOOK_CLAVE'] && $fila($idBeta, 'culqi', 'pruebas')['C_SECRETO'] !== $fila($idAlfa, 'culqi', 'pruebas')['C_SECRETO']);
$pdo->exec("UPDATE T_CREDENCIALES SET C_SECRETO = (SELECT C_SECRETO FROM (SELECT C_SECRETO FROM T_CREDENCIALES WHERE ID_EMPRESA = $idAlfa AND C_PASARELA = 'culqi' AND C_AMBIENTE = 'pruebas') x) WHERE ID_EMPRESA = $idBeta AND C_PASARELA = 'culqi'");
espera('un sobre copiado de otra empresa no se descifra', 500, http('POST', '/pasarelas/culqi/pruebas/validar', $tokenBeta));
espera('beta se repara con sus llaves', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenBeta, $culqiPruebas));

echo "\ndesconectar\n";
espera('desconectar 200', 200, http('DELETE', '/pasarelas/niubiz/pruebas', $tokenAlfa));
$guardadaNiubiz = $fila($idAlfa, 'niubiz', 'pruebas');
check('el secreto queda en NULL y la conexion inactiva', $guardadaNiubiz['C_SECRETO'] === null && (int) $guardadaNiubiz['F_STATUS'] === 0 && (int) $guardadaNiubiz['F_ACTIVA'] === 0 && $guardadaNiubiz['C_PISTAS'] === '[]', $guardadaNiubiz);
$r = espera('la lista ya no la muestra', 200, http('GET', '/pasarelas', $tokenAlfa));
check('niubiz vuelve a estar sin conectar', $r['pasarelas'][1]['conexiones']['pruebas'] === null && $r['pasarelas'][0]['conexiones']['pruebas'] !== null, $r);
espera('desconectar dos veces 404', 404, http('DELETE', '/pasarelas/niubiz/pruebas', $tokenAlfa));
espera('validar una desconectada 404', 404, http('POST', '/pasarelas/niubiz/pruebas/validar', $tokenAlfa));
espera('reconectar sin la clave 422', 422, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, ['valores' => ['merchant_id_pen' => '456879852', 'usuario' => 'user@bueno.com']]));
$r = espera('reconectar con todo 200', 200, http('PUT', '/pasarelas/niubiz/pruebas', $tokenAlfa, $niubizPruebas));
$nueva = $fila($idAlfa, 'niubiz', 'pruebas');
check('reconectar reutiliza la fila y deja la conexion activa', $nueva['ID'] === $guardadaNiubiz['ID'] && (int) $nueva['F_STATUS'] === 1 && (int) $nueva['F_ACTIVA'] === 1 && str_starts_with($nueva['C_SECRETO'], 'v1:') && $r['conexion']['monedas'] === ['PEN', 'USD'], $nueva);

echo "\nmodo simulado\n";
$antesCulqi = $llamadas('culqi');
$r = espera('el modo simulado se informa', 200, http('GET', '/pasarelas', $tokenAlfa, puertoDestino: $puertoSimulado));
check('la api simulada dice simulado', $r['modo'] === 'simulado', $r['modo'] ?? null);
$simulado = fn(string $sk) => ['valores' => ['llave_publica' => 'pk_test_simulada1234', 'llave_secreta' => $sk]];
espera('simulado acepta llaves de formato correcto sin red', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $simulado('sk_test_normal1234567'), puertoDestino: $puertoSimulado));
espera('simulado rechaza con la palabra rechazar 422', 422, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $simulado('sk_test_rechazar1234'), puertoDestino: $puertoSimulado));
espera('simulado cae con la palabra caida 502', 502, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $simulado('sk_test_caida1234567'), puertoDestino: $puertoSimulado));
espera('simulado exige el formato 422', 422, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $simulado('sk_test_x'), puertoDestino: $puertoSimulado));
check('el modo simulado no llamo a culqi', $llamadas('culqi') === $antesCulqi);
espera('alfa vuelve a sus llaves reales', 200, http('PUT', '/pasarelas/culqi/pruebas', $tokenAlfa, $culqiPruebas));

echo "\nauditoria y logs\n";
$acciones = $pdo->query("SELECT C_ACCION, COUNT(*) FROM T_AUDITORIA WHERE ID_EMPRESA = $idAlfa AND C_ACCION LIKE 'pasarela_%' GROUP BY C_ACCION")->fetchAll(PDO::FETCH_KEY_PAIR);
check('conectar validar activar y desconectar quedan auditados', isset($acciones['pasarela_conectada'], $acciones['pasarela_validada'], $acciones['pasarela_activada'], $acciones['pasarela_desactivada'], $acciones['pasarela_desconectada']), $acciones);
$detalle = (string) $pdo->query("SELECT GROUP_CONCAT(C_DETALLE) FROM T_AUDITORIA WHERE C_ACCION LIKE 'pasarela_%'")->fetchColumn();
check('la auditoria guarda nombres de campos y ningun valor', !str_contains($detalle, $skBueno) && !str_contains($detalle, $claveNiubiz) && !str_contains($detalle, $pkBueno) && str_contains($detalle, 'llave_secreta'), $detalle);
$logs = '';
foreach (glob("$tmp/storage/*.log") as $log) {
    $logs .= file_get_contents($log);
}
foreach ([$skBueno, $skMalo, $skCaida, $skLive, $claveNiubiz, 'user@bueno.com:'] as $secreto) {
    check("el log no contiene $secreto", !str_contains($logs, $secreto));
}
check('el log no trae la cabecera Authorization', !preg_match('/Authorization:\s*(Bearer|Basic)\s+\S+/i', $logs));
$rastro = (string) $pdo->query("SELECT GROUP_CONCAT(CONCAT_WS(' ', C_PUBLICO, C_PISTAS)) FROM T_CREDENCIALES")->fetchColumn();
check('ninguna columna legible de la base guarda un secreto', !str_contains($rastro, $skBueno) && !str_contains($rastro, $skLive) && !str_contains($rastro, $claveNiubiz));
