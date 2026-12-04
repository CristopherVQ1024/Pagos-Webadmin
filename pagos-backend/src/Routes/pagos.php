<?php

use App\Controllers\PagoController;

$app->get('/pagos', [PagoController::class, 'listar']);
$app->post('/pagos', [PagoController::class, 'crear']);
$app->get('/pagos/{id:[0-9]+}', [PagoController::class, 'ver']);
$app->post('/pagos/{id:[0-9]+}/anular', [PagoController::class, 'anular']);
$app->post('/pagos/{id:[0-9]+}/revisado', [PagoController::class, 'revisado']);
