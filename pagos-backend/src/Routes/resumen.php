<?php

use App\Controllers\ResumenController;

$app->get('/resumen', [ResumenController::class, 'ver']);
