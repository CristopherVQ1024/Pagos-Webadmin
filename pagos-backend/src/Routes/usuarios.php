<?php

use App\Controllers\UsuarioController;

$app->get('/usuarios', [UsuarioController::class, 'listar']);
$app->post('/usuarios', [UsuarioController::class, 'crear']);
$app->put('/usuarios/{id:[0-9]+}', [UsuarioController::class, 'actualizar']);
$app->delete('/usuarios/{id:[0-9]+}', [UsuarioController::class, 'desactivar']);
