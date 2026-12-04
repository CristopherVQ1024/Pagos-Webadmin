<?php

use App\Controllers\PublicoController;

$app->get('/publico/pagos/{codigo:[a-f0-9]{24}}', [PublicoController::class, 'ver']);
$app->post('/publico/pagos/{codigo:[a-f0-9]{24}}/intentos', [PublicoController::class, 'intento']);
$app->post('/publico/pagos/{codigo:[a-f0-9]{24}}/intentos/{id:[0-9]+}/confirmar', [PublicoController::class, 'confirmar']);
$app->map(['GET', 'POST'], '/publico/pagos/{codigo:[a-f0-9]{24}}/intentos/{id:[0-9]+}/retorno', [PublicoController::class, 'retorno']);
