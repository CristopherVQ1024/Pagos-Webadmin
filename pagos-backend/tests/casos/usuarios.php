<?php

espera('usuarios sin token 401', 401, http('GET', '/usuarios'));
espera('operador no lista 403', 403, http('GET', '/usuarios', $tokenOperador));
espera('operador no crea 403', 403, http('POST', '/usuarios', $tokenOperador, ['correo' => 'x@correo.com', 'nombre' => 'X', 'rol' => 'admin', 'clave' => 'clave-operador-1']));
espera('operador no edita 403', 403, http('PUT', '/usuarios/1', $tokenOperador, ['rol' => 'admin']));
espera('operador no desactiva 403', 403, http('DELETE', '/usuarios/1', $tokenOperador));

$r = espera('admin lista 200', 200, http('GET', '/usuarios', $tokenAlfa));
check('la lista trae al admin y al operador sin la clave', count($r['usuarios']) === 2 && !str_contains(json_encode($r), 'CLAVE') && !str_contains(json_encode($r), 'hash'), $r);
$idAdmin = $A['usuario']['id'];
$idOperador = $login['usuario']['id'];
check('la lista tiene la forma del contrato', array_keys($r['usuarios'][0]) === ['id', 'correo', 'nombre', 'rol', 'activo', 'ultimo_acceso'], $r);
$r = espera('lista con limite', 200, http('GET', '/usuarios?limit=1', $tokenAlfa));
check('limite de la lista', count($r['usuarios']) === 1 && $r['usuarios'][0]['id'] === $idOperador, $r);
$r = espera('lista con antes_de', 200, http('GET', "/usuarios?limit=5&antes_de=$idOperador", $tokenAlfa));
check('antes_de pagina la lista', count($r['usuarios']) === 1 && $r['usuarios'][0]['id'] === $idAdmin, $r);
$r = espera('lista de la otra empresa', 200, http('GET', '/usuarios', $tokenBeta));
check('la otra empresa ve solo lo suyo', count($r['usuarios']) === 1 && $r['usuarios'][0]['correo'] === 'beta@correo.com', $r);

$nuevo = ['correo' => 'nuevo@correo.com', 'nombre' => 'Nuevo', 'rol' => 'operador', 'clave' => 'clave-nuevo-123'];
$invalidos = [
    'correo invalido' => ['correo' => 'nuevo'],
    'correo como arreglo' => ['correo' => ['nuevo@correo.com']],
    'nombre vacio' => ['nombre' => ''],
    'nombre largo' => ['nombre' => str_repeat('n', 151)],
    'rol desconocido' => ['rol' => 'superadmin'],
    'rol como arreglo' => ['rol' => ['admin']],
    'clave corta' => ['clave' => 'corta'],
    'clave como arreglo' => ['clave' => ['clave-nuevo-123']],
];
foreach ($invalidos as $nombre => $cambio) {
    espera("crear usuario $nombre 422", 422, http('POST', '/usuarios', $tokenAlfa, array_replace($nuevo, $cambio)));
}
$sinRol = $nuevo;
unset($sinRol['rol']);
espera('crear usuario sin rol 422', 422, http('POST', '/usuarios', $tokenAlfa, $sinRol));
$r = espera('crear usuario 201', 201, http('POST', '/usuarios', $tokenAlfa, $nuevo));
$idNuevo = $r['usuario']['id'];
check('usuario creado', $r['usuario']['correo'] === 'nuevo@correo.com' && $r['usuario']['rol'] === 'operador' && $r['usuario']['activo'] === true, $r);
espera('correo repetido en la empresa 409', 409, http('POST', '/usuarios', $tokenAlfa, $nuevo));
espera('correo de otra empresa 409', 409, http('POST', '/usuarios', $tokenAlfa, array_replace($nuevo, ['correo' => 'BETA@correo.com'])));
espera('el usuario nuevo entra', 200, http('POST', '/auth/login', datos: ['correo' => 'nuevo@correo.com', 'clave' => 'clave-nuevo-123'], ip: '10.6.0.1'));
$empresaNuevo = $pdo->query("SELECT ID_EMPRESA FROM T_USUARIOS WHERE ID = $idNuevo")->fetchColumn();
check('el usuario queda en la empresa del admin', (int) $empresaNuevo === $idAlfa);

$r = espera('editar nombre 200', 200, http('PUT', "/usuarios/$idNuevo", $tokenAlfa, ['nombre' => 'Nuevo Nombre']));
check('editar conserva lo que no llega', $r['usuario']['nombre'] === 'Nuevo Nombre' && $r['usuario']['rol'] === 'operador', $r);
espera('editar nombre vacio 422', 422, http('PUT', "/usuarios/$idNuevo", $tokenAlfa, ['nombre' => '']));
espera('editar rol desconocido 422', 422, http('PUT', "/usuarios/$idNuevo", $tokenAlfa, ['rol' => 'dueno']));
espera('editar clave corta 422', 422, http('PUT', "/usuarios/$idNuevo", $tokenAlfa, ['clave' => 'corta']));
espera('el admin cambia la clave de otro', 200, http('PUT', "/usuarios/$idNuevo", $tokenAlfa, ['clave' => 'clave-reset-456']));
espera('la clave anterior ya no entra', 422, http('POST', '/auth/login', datos: ['correo' => 'nuevo@correo.com', 'clave' => 'clave-nuevo-123'], ip: '10.6.0.2'));
espera('la clave nueva entra', 200, http('POST', '/auth/login', datos: ['correo' => 'nuevo@correo.com', 'clave' => 'clave-reset-456'], ip: '10.6.0.2'));
espera('editar usuario de otra empresa 404', 404, http('PUT', '/usuarios/' . $B['usuario']['id'], $tokenAlfa, ['nombre' => 'Robado']));
check('el usuario de la otra empresa no cambio', $pdo->query('SELECT C_NOMBRE FROM T_USUARIOS WHERE ID = ' . $B['usuario']['id'])->fetchColumn() === 'Admin Empresa Beta');
espera('editar usuario inexistente 404', 404, http('PUT', '/usuarios/999999', $tokenAlfa, ['nombre' => 'X']));

espera('nadie cambia su propio rol 403', 403, http('PUT', "/usuarios/$idAdmin", $tokenAlfa, ['rol' => 'operador']));
$r = espera('repetir el mismo rol propio es inocuo', 200, http('PUT', "/usuarios/$idAdmin", $tokenAlfa, ['rol' => 'admin', 'nombre' => 'Ana Admin']));
check('el admin sigue siendo admin', $r['usuario']['rol'] === 'admin' && $r['usuario']['nombre'] === 'Ana Admin', $r);
espera('la clave propia no se cambia por aqui 422', 422, http('PUT', "/usuarios/$idAdmin", $tokenAlfa, ['clave' => 'clave-propia-789']));
espera('nadie se desactiva a si mismo 403', 403, http('DELETE', "/usuarios/$idAdmin", $tokenAlfa));
$r = espera('el admin sigue vivo', 200, http('GET', '/auth/me', $tokenAlfa));

$subido = espera('promueve a admin', 200, http('PUT', "/usuarios/$idNuevo", $tokenAlfa, ['rol' => 'admin']));
$nuevoLogin = espera('el nuevo admin entra', 200, http('POST', '/auth/login', datos: ['correo' => 'nuevo@correo.com', 'clave' => 'clave-reset-456'], ip: '10.6.0.3'));
espera('el nuevo admin ya lista usuarios', 200, http('GET', '/usuarios', $nuevoLogin['token']));
espera('el operador no se sube el rol 403', 403, http('PUT', "/usuarios/$idOperador", $tokenOperador, ['rol' => 'admin']));

$resultados = [];
$multi = curl_multi_init();
$manejadores = [];
foreach ([[$tokenAlfa, $idNuevo], [$nuevoLogin['token'], $idAdmin]] as [$token, $objetivo]) {
    $ch = curl_init("http://127.0.0.1:$puerto/usuarios/$objetivo");
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => json_encode(['rol' => 'operador']),
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token", 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    curl_multi_add_handle($multi, $ch);
    $manejadores[] = $ch;
}
do {
    curl_multi_exec($multi, $activos);
    curl_multi_select($multi, 0.2);
} while ($activos);
foreach ($manejadores as $ch) {
    $resultados[] = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
}
sort($resultados);
check('dos admins que se degradan a la vez: uno pasa y el otro es rechazado', $resultados[0] === 200 && in_array($resultados[1], [403, 409], true), $resultados);
check('siempre queda un admin', (int) $pdo->query("SELECT COUNT(*) FROM T_USUARIOS WHERE ID_EMPRESA = $idAlfa AND C_ROL = 'admin' AND F_STATUS = 1")->fetchColumn() === 1);

$admins = $pdo->query("SELECT ID FROM T_USUARIOS WHERE ID_EMPRESA = $idAlfa AND C_ROL = 'admin' AND F_STATUS = 1")->fetchColumn();
$tokenSobreviviente = (int) $admins === $idAdmin ? $tokenAlfa : $nuevoLogin['token'];
$otro = (int) $admins === $idAdmin ? $idNuevo : $idAdmin;
espera('el sobreviviente puede desactivar al otro usuario', 200, http('DELETE', "/usuarios/$otro", $tokenSobreviviente));

espera('desactivar usuario de otra empresa 404', 404, http('DELETE', '/usuarios/' . $B['usuario']['id'], $tokenAlfa));
espera('desactivar usuario inexistente 404', 404, http('DELETE', '/usuarios/999999', $tokenAlfa));
espera('desactivar a un desactivado 404', 404, http('DELETE', "/usuarios/$otro", $tokenSobreviviente));
check('el usuario desactivado conserva su fila', (int) $pdo->query("SELECT F_STATUS FROM T_USUARIOS WHERE ID = $otro")->fetchColumn() === 0);
$correoOtro = $pdo->query("SELECT C_EMAIL FROM T_USUARIOS WHERE ID = $otro")->fetchColumn();
espera('el desactivado no entra', 422, http('POST', '/auth/login', datos: ['correo' => $correoOtro, 'clave' => $otro === $idNuevo ? 'clave-reset-456' : 'clave-segura-123'], ip: '10.6.0.4'));
$tokenDesactivado = $otro === $idNuevo ? $nuevoLogin['token'] : $tokenAlfa;
$r = espera('su token deja de servir 401', 401, http('GET', '/auth/me', $tokenDesactivado));
check('codigo de usuario no disponible', ($r['codigo'] ?? '') === 'usuario_no_disponible', $r);

$r = espera('la lista conserva al desactivado', 200, http('GET', '/usuarios', $tokenSobreviviente));
check('el desactivado aparece como inactivo', count(array_filter($r['usuarios'], fn($u) => $u['id'] === $otro && $u['activo'] === false)) === 1, $r);
espera('editar a un desactivado 404', 404, http('PUT', "/usuarios/$otro", $tokenSobreviviente, ['nombre' => 'X']));
check('usuarios auditados', (int) $pdo->query("SELECT COUNT(*) FROM T_AUDITORIA WHERE ID_EMPRESA = $idAlfa AND C_ACCION LIKE 'usuario_%'")->fetchColumn() >= 6);
