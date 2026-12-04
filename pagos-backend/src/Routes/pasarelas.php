<?php

use App\Controllers\PasarelaController;

$app->get('/pasarelas', [PasarelaController::class, 'listar']);
$app->put('/pasarelas/{pasarela:[a-z]+}/{ambiente:pruebas|produccion}', [PasarelaController::class, 'conectar']);
$app->post('/pasarelas/{pasarela:[a-z]+}/{ambiente:pruebas|produccion}/validar', [PasarelaController::class, 'validar']);
$app->put('/pasarelas/{pasarela:[a-z]+}/{ambiente:pruebas|produccion}/activa', [PasarelaController::class, 'activa']);
$app->delete('/pasarelas/{pasarela:[a-z]+}/{ambiente:pruebas|produccion}', [PasarelaController::class, 'desconectar']);
