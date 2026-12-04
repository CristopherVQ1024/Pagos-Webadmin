<?php

$A = registrar('Empresa Alfa', 'alfa@correo.com');
$B = registrar('Empresa Beta', 'beta@correo.com');
$tokenAlfa = $A['token'];
$tokenBeta = $B['token'];
$idAlfa = $A['usuario']['empresa']['id'];

$r = espera('crea operador', 201, http('POST', '/usuarios', $tokenAlfa, ['correo' => 'op-alfa@correo.com', 'nombre' => 'Operador Alfa', 'rol' => 'operador', 'clave' => 'clave-operador-1']));
$login = espera('operador entra', 200, http('POST', '/auth/login', datos: ['correo' => 'op-alfa@correo.com', 'clave' => 'clave-operador-1'], ip: '10.5.0.1'));
$tokenOperador = $login['token'];

espera('empresa sin token 401', 401, http('GET', '/empresa'));
$r = espera('ver empresa 200', 200, http('GET', '/empresa', $tokenAlfa));
check('empresa con sus datos', $r['empresa']['nombre'] === 'Empresa Alfa' && $r['empresa']['slug'] === 'empresa-alfa' && $r['empresa']['ambiente'] === 'pruebas' && $r['empresa']['ruc'] === null, $r);
espera('operador ve la empresa', 200, http('GET', '/empresa', $tokenOperador));
espera('operador no edita la empresa 403', 403, http('PUT', '/empresa', $tokenOperador, ['nombre' => 'Hackeada']));
espera('operador no cambia el ambiente 403', 403, http('PUT', '/empresa/ambiente', $tokenOperador, ['ambiente' => 'produccion']));
check('la empresa sigue igual tras el 403', $pdo->query("SELECT C_NOMBRE FROM T_EMPRESAS WHERE ID = $idAlfa")->fetchColumn() === 'Empresa Alfa');

espera('empresa nombre vacio 422', 422, http('PUT', '/empresa', $tokenAlfa, ['nombre' => '']));
espera('empresa nombre como arreglo 422', 422, http('PUT', '/empresa', $tokenAlfa, ['nombre' => ['x']]));
espera('empresa nombre largo 422', 422, http('PUT', '/empresa', $tokenAlfa, ['nombre' => str_repeat('a', 151)]));
espera('empresa ruc invalido 422', 422, http('PUT', '/empresa', $tokenAlfa, ['ruc' => '123']));
espera('empresa ruc como arreglo 422', 422, http('PUT', '/empresa', $tokenAlfa, ['ruc' => ['20123456789']]));
espera('empresa correo invalido 422', 422, http('PUT', '/empresa', $tokenAlfa, ['correo' => 'sin-arroba']));
$r = espera('edita ruc y correo', 200, http('PUT', '/empresa', $tokenAlfa, ['ruc' => '20123456789', 'correo' => 'contacto@alfa.pe']));
check('editar guarda ruc y correo', $r['empresa']['ruc'] === '20123456789' && $r['empresa']['correo'] === 'contacto@alfa.pe' && $r['empresa']['nombre'] === 'Empresa Alfa', $r);
$r = espera('edita nombre e intenta cambiar el slug', 200, http('PUT', '/empresa', $tokenAlfa, ['nombre' => 'Alfa SAC', 'slug' => 'otro-slug', 'ambiente' => 'produccion', 'id' => 999]));
check('el nombre cambia y el slug no', $r['empresa']['nombre'] === 'Alfa SAC' && $r['empresa']['slug'] === 'empresa-alfa' && $r['empresa']['ambiente'] === 'pruebas' && $r['empresa']['id'] === $idAlfa, $r);
$r = espera('limpia el ruc', 200, http('PUT', '/empresa', $tokenAlfa, ['ruc' => '']));
check('ruc vacio queda nulo y el correo se conserva', $r['empresa']['ruc'] === null && $r['empresa']['correo'] === 'contacto@alfa.pe', $r);
$r = espera('la otra empresa no cambio', 200, http('GET', '/empresa', $tokenBeta));
check('empresa beta intacta', $r['empresa']['nombre'] === 'Empresa Beta' && $r['empresa']['id'] !== $idAlfa, $r);

espera('ambiente invalido 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'otro']));
espera('ambiente como arreglo 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => ['produccion']]));
espera('ambiente vacio 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, []));
espera('produccion sin credencial 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
espera('pruebas siempre se puede 200', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'pruebas']));

$credencial = $pdo->prepare("INSERT INTO T_CREDENCIALES (ID_EMPRESA, C_PASARELA, C_AMBIENTE, C_PUBLICO, C_SECRETO, C_PISTAS, C_WEBHOOK_CLAVE, C_VALIDACION, F_ACTIVA) VALUES (?, 'culqi', ?, '{}', 'v1:x', '{}', ?, ?, ?)");
$credencial->execute([$idAlfa, 'produccion', bin2hex(random_bytes(16)), 'invalida', 1]);
espera('produccion con credencial invalida 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
$pdo->exec("UPDATE T_CREDENCIALES SET C_VALIDACION = 'valida', F_ACTIVA = 0 WHERE ID_EMPRESA = $idAlfa");
espera('produccion con credencial inactiva 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
$pdo->exec("UPDATE T_CREDENCIALES SET F_ACTIVA = 1, C_SECRETO = NULL WHERE ID_EMPRESA = $idAlfa");
espera('produccion con credencial sin secreto 422', 422, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
$pdo->exec("UPDATE T_CREDENCIALES SET C_SECRETO = 'v1:x' WHERE ID_EMPRESA = $idAlfa");
espera('empresa beta no usa la credencial de alfa 422', 422, http('PUT', '/empresa/ambiente', $tokenBeta, ['ambiente' => 'produccion']));
$r = espera('produccion con credencial valida 200', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'produccion']));
check('ambiente cambia a produccion', $r['empresa']['ambiente'] === 'produccion', $r);
$r = espera('empresa refleja el ambiente', 200, http('GET', '/empresa', $tokenAlfa));
check('ambiente guardado', $r['empresa']['ambiente'] === 'produccion', $r);
espera('vuelve a pruebas', 200, http('PUT', '/empresa/ambiente', $tokenAlfa, ['ambiente' => 'pruebas']));
check('cambios de empresa auditados', (int) $pdo->query("SELECT COUNT(*) FROM T_AUDITORIA WHERE ID_EMPRESA = $idAlfa AND C_ACCION IN ('empresa_actualizada', 'ambiente_cambiado')")->fetchColumn() === 5);
check('la auditoria no guarda valores', !str_contains((string) $pdo->query("SELECT GROUP_CONCAT(C_DETALLE) FROM T_AUDITORIA WHERE ID_EMPRESA = $idAlfa")->fetchColumn(), '20123456789'));
