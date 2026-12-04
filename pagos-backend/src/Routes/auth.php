<?php

use App\Controllers\AuthController;

$app->post('/auth/registro', [AuthController::class, 'registro']);
$app->post('/auth/login', [AuthController::class, 'login']);
$app->get('/auth/me', [AuthController::class, 'me']);
$app->post('/auth/renovar', [AuthController::class, 'renovar']);
$app->post('/auth/logout', [AuthController::class, 'logout']);
$app->put('/auth/clave', [AuthController::class, 'clave']);
