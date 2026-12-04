<?php

use Firebase\JWT\JWT;

$front = 'http://localhost:4200';
$permitido = "access-control-allow-origin: $front";

$r = http('GET', '/ping');
check('ping', $r['code'] === 200 && $r['body']['status'] === true, $r);
espera('ruta inexistente 404', 404, http('GET', '/no-existe'));
check('origen permitido', str_contains(http('GET', '/ping', origen: $front)['headers'], $permitido));
check('origen no listado', !str_contains(http('GET', '/ping', origen: 'http://otro.com')['headers'], 'access-control-allow-origin'));
espera('preflight 204', 204, http('OPTIONS', '/auth/me', origen: $front));
$r = http('GET', '/auth/me', origen: $front);
check('sin token 401 con cors', $r['code'] === 401 && str_contains($r['headers'], $permitido), $r);
check('sin token codigo', ($r['body']['codigo'] ?? '') === 'sin_token', $r);
$r = espera('token falso 401', 401, http('GET', '/auth/me', 'abc.def.ghi'));
check('token falso codigo', ($r['codigo'] ?? '') === 'token_invalido', $r);
$vencido = JWT::encode(['id_usuario' => 1, 'iat' => time() - 900000, 'exp' => time() - 300000], $secreto, 'HS256');
$r = espera('token vencido 401', 401, http('GET', '/auth/me', $vencido, origen: $front));
check('token vencido codigo', ($r['codigo'] ?? '') === 'sesion_vencida', $r);
$firmaAjena = JWT::encode(['id_usuario' => 1, 'exp' => time() + 600], bin2hex(random_bytes(32)), 'HS256');
espera('token firmado con otra clave 401', 401, http('GET', '/auth/me', $firmaAjena));
$sinUsuario = JWT::encode(['id_usuario' => 999999, 'iat' => time(), 'exp' => time() + 600], $secreto, 'HS256');
$r = espera('usuario inexistente 401', 401, http('GET', '/auth/me', $sinUsuario));
check('usuario inexistente codigo', ($r['codigo'] ?? '') === 'usuario_no_disponible', $r);

$sinLlave = array_diff_key($env, ['PAGOS_LLAVE_CIFRADO' => 1]);
$llaveCorta = ['PAGOS_LLAVE_CIFRADO' => base64_encode('llave-muy-corta')] + $env;
foreach (['sin llave de cifrado' => $sinLlave, 'con llave corta' => $llaveCorta, 'con modo invalido' => ['PAGOS_MODO' => 'otro'] + $env] as $nombre => $entorno) {
    $falso = servidor($comando($puertoArranque), $tmp, $entorno, $puertoArranque);
    $r = http('GET', '/ping', puertoDestino: $puertoArranque);
    check("la API no arranca $nombre", $r['code'] === 500 && !is_array($r['body']), $r);
    detener($falso, $puertoArranque);
}
$falso = servidor($comando($puertoArranque), $tmp, $env, $puertoArranque);
check('arranca con la configuracion correcta', http('GET', '/ping', puertoDestino: $puertoArranque)['code'] === 200);
detener($falso, $puertoArranque);

espera('registro vacio 422', 422, http('POST', '/auth/registro', datos: [], ip: '10.1.0.1'));
$valido = ['empresa' => 'Bodega Ana', 'nombre' => 'Ana', 'correo' => 'ana@correo.com', 'clave' => 'clave-segura-123'];
$invalidos = [
    'empresa como arreglo' => ['empresa' => ['x']],
    'empresa larga' => ['empresa' => str_repeat('a', 151)],
    'nombre vacio' => ['nombre' => ''],
    'nombre como arreglo' => ['nombre' => ['x']],
    'correo invalido' => ['correo' => 'ana@'],
    'correo como arreglo' => ['correo' => ['a@b.com']],
    'clave corta' => ['clave' => '123456789'],
    'clave larga' => ['clave' => str_repeat('a', 73)],
    'clave como arreglo' => ['clave' => ['clave-segura-123']],
    'ruc invalido' => ['ruc' => '1234'],
];
foreach ($invalidos as $nombre => $cambio) {
    espera("registro $nombre 422", 422, http('POST', '/auth/registro', datos: array_replace($valido, $cambio), ip: '10.1.0.1'));
}
check('el registro invalido no crea nada', (int) $pdo->query('SELECT COUNT(*) FROM T_EMPRESAS')->fetchColumn() === 0);

$r = espera('registro 201', 201, http('POST', '/auth/registro', datos: $valido + ['ruc' => '20123456789'], ip: '10.1.0.2'));
$tokenA = $r['token'];
$idAdminA = $r['usuario']['id'];
check('registro entrega sesion de admin', ($r['expira'] ?? 0) > time() + 80000 && $r['usuario']['rol'] === 'admin' && $r['usuario']['correo'] === 'ana@correo.com', $r);
check('empresa con slug y ambiente de pruebas', $r['usuario']['empresa']['slug'] === 'bodega-ana' && $r['usuario']['empresa']['ambiente'] === 'pruebas' && $r['usuario']['empresa']['ruc'] === '20123456789', $r);
check('la respuesta no trae la clave', !str_contains(json_encode($r), 'CLAVE') && !str_contains(json_encode($r), '2y$'));
$hash = $pdo->query("SELECT C_CLAVE_HASH FROM T_USUARIOS WHERE C_EMAIL = 'ana@correo.com'")->fetchColumn();
check('la clave se guarda con hash', str_starts_with($hash, '$2y$') && !str_contains($hash, 'clave-segura-123'));
espera('correo repetido 409', 409, http('POST', '/auth/registro', datos: array_replace($valido, ['correo' => 'ANA@correo.com', 'empresa' => 'Otra']), ip: '10.1.0.3'));
check('el correo repetido no deja empresa huerfana', (int) $pdo->query('SELECT COUNT(*) FROM T_EMPRESAS')->fetchColumn() === 1);
$r = espera('mismo nombre de empresa 201', 201, http('POST', '/auth/registro', datos: array_replace($valido, ['correo' => 'ana2@correo.com']), ip: '10.1.0.4'));
check('el slug se mantiene unico', $r['usuario']['empresa']['slug'] !== 'bodega-ana' && str_starts_with($r['usuario']['empresa']['slug'], 'bodega-ana-'), $r);
$r = espera('nombre con tildes 201', 201, http('POST', '/auth/registro', datos: array_replace($valido, ['correo' => 'pan@correo.com', 'empresa' => 'Panadería Ñandú']), ip: '10.1.0.5'));
check('slug sin tildes', $r['usuario']['empresa']['slug'] === 'panaderia-nandu', $r);
check('registro auditado', (int) $pdo->query("SELECT COUNT(*) FROM T_AUDITORIA WHERE C_ACCION = 'registro'")->fetchColumn() === 3);

for ($i = 1; $i <= 5; $i++) {
    espera("registro $i de la misma ip", 201, http('POST', '/auth/registro', datos: ['empresa' => "Tope $i", 'nombre' => 'T', 'correo' => "tope$i@correo.com", 'clave' => 'clave-segura-123'], ip: '10.2.0.1'));
}
espera('registro 6 de la misma ip 429', 429, http('POST', '/auth/registro', datos: ['empresa' => 'Tope 6', 'nombre' => 'T', 'correo' => 'tope6@correo.com', 'clave' => 'clave-segura-123'], ip: '10.2.0.1'));
espera('otra ip registra', 201, http('POST', '/auth/registro', datos: ['empresa' => 'Tope 6', 'nombre' => 'T', 'correo' => 'tope6@correo.com', 'clave' => 'clave-segura-123'], ip: '10.2.0.2'));

espera('login vacio 422', 422, http('POST', '/auth/login', datos: [], ip: '10.3.0.1'));
espera('login clave como arreglo 422', 422, http('POST', '/auth/login', datos: ['correo' => 'ana@correo.com', 'clave' => ['x']], ip: '10.3.0.1'));
espera('login correo como arreglo 422', 422, http('POST', '/auth/login', datos: ['correo' => ['ana@correo.com'], 'clave' => 'x'], ip: '10.3.0.1'));
$mal = espera('login clave equivocada 422', 422, http('POST', '/auth/login', datos: ['correo' => 'ana@correo.com', 'clave' => 'clave-equivocada'], ip: '10.3.0.1'));
$noExiste = espera('login correo inexistente 422', 422, http('POST', '/auth/login', datos: ['correo' => 'nadie@correo.com', 'clave' => 'clave-equivocada'], ip: '10.3.0.1'));
check('el mensaje no delata si el correo existe', $mal['error'] === $noExiste['error'] && $mal['error'] === 'Correo o clave incorrectos', [$mal, $noExiste]);
$r = espera('login 200', 200, http('POST', '/auth/login', datos: ['correo' => 'Ana@Correo.com', 'clave' => 'clave-segura-123'], ip: '10.3.0.1'));
check('login entrega sesion', $r['usuario']['id'] === $idAdminA && $r['usuario']['empresa']['nombre'] === 'Bodega Ana' && ($r['token'] ?? '') !== '', $r);
check('login actualiza el ultimo acceso', $pdo->query("SELECT D_ULTIMO_ACCESO FROM T_USUARIOS WHERE ID = $idAdminA")->fetchColumn() !== null);

espera('limite por correo: fallo 1', 422, http('POST', '/auth/login', datos: ['correo' => 'tope1@correo.com', 'clave' => 'mala-clave-1'], ip: '10.3.1.1'));
for ($i = 2; $i <= 5; $i++) {
    espera("limite por correo: fallo $i", 422, http('POST', '/auth/login', datos: ['correo' => 'tope1@correo.com', 'clave' => "mala-clave-$i"], ip: '10.3.1.' . $i));
}
espera('limite por correo: el sexto intento 429 aun con la clave buena', 429, http('POST', '/auth/login', datos: ['correo' => 'tope1@correo.com', 'clave' => 'clave-segura-123'], ip: '10.3.1.9'));
espera('limite por correo: otro correo sigue entrando', 200, http('POST', '/auth/login', datos: ['correo' => 'tope2@correo.com', 'clave' => 'clave-segura-123'], ip: '10.3.1.9'));

for ($i = 1; $i <= 30; $i++) {
    espera("limite por ip: fallo $i", 422, http('POST', '/auth/login', datos: ['correo' => "ip$i@correo.com", 'clave' => 'mala-clave'], ip: '10.3.2.1'));
}
espera('limite por ip: el intento 31 da 429', 429, http('POST', '/auth/login', datos: ['correo' => 'tope3@correo.com', 'clave' => 'clave-segura-123'], ip: '10.3.2.1'));

$r = espera('me 200', 200, http('GET', '/auth/me', $tokenA));
check('me devuelve el usuario y su empresa', $r['usuario']['id'] === $idAdminA && $r['usuario']['empresa']['slug'] === 'bodega-ana', $r);
espera('renovar sin token 401', 401, http('POST', '/auth/renovar'));
espera('renovar con token vencido 401', 401, http('POST', '/auth/renovar', $vencido));
$r = espera('renovar 200', 200, http('POST', '/auth/renovar', $tokenA));
check('renovar entrega token nuevo', ($r['token'] ?? '') !== '' && $r['token'] !== $tokenA && $r['usuario']['rol'] === 'admin', $r);
espera('token renovado sirve', 200, http('GET', '/auth/me', $r['token']));
espera('token anterior sigue sirviendo', 200, http('GET', '/auth/me', $tokenA));

$s = espera('sesion para cerrar', 200, http('POST', '/auth/login', datos: ['correo' => 'ana@correo.com', 'clave' => 'clave-segura-123'], ip: '10.3.0.2'));
espera('logout 200', 200, http('POST', '/auth/logout', $s['token']));
$r = espera('token cerrado 401', 401, http('GET', '/auth/me', $s['token']));
check('token cerrado codigo', ($r['codigo'] ?? '') === 'sesion_cerrada', $r);
espera('otro token del mismo usuario sigue', 200, http('GET', '/auth/me', $tokenA));

$r = http('POST', '/auth/registro', datos: ['empresa' => 'Clave SA', 'nombre' => 'C', 'correo' => 'clave@correo.com', 'clave' => 'clave-original-1'], ip: '10.4.0.1');
$tokenClave = $r['body']['token'];
espera('clave: actual equivocada 422', 422, http('PUT', '/auth/clave', $tokenClave, ['actual' => 'otra-cosa-larga', 'nueva' => 'clave-nueva-1234']));
espera('clave: nueva corta 422', 422, http('PUT', '/auth/clave', $tokenClave, ['actual' => 'clave-original-1', 'nueva' => 'corta']));
espera('clave: actual como arreglo 422', 422, http('PUT', '/auth/clave', $tokenClave, ['actual' => ['x'], 'nueva' => 'clave-nueva-1234']));
espera('clave: sin token 401', 401, http('PUT', '/auth/clave', datos: ['actual' => 'clave-original-1', 'nueva' => 'clave-nueva-1234']));
espera('clave: cambia 200', 200, http('PUT', '/auth/clave', $tokenClave, ['actual' => 'clave-original-1', 'nueva' => 'clave-nueva-1234']));
espera('clave: la anterior ya no entra', 422, http('POST', '/auth/login', datos: ['correo' => 'clave@correo.com', 'clave' => 'clave-original-1'], ip: '10.4.0.2'));
espera('clave: la nueva entra', 200, http('POST', '/auth/login', datos: ['correo' => 'clave@correo.com', 'clave' => 'clave-nueva-1234'], ip: '10.4.0.2'));
check('clave auditada', (int) $pdo->query("SELECT COUNT(*) FROM T_AUDITORIA WHERE C_ACCION = 'clave_cambiada'")->fetchColumn() === 1);
