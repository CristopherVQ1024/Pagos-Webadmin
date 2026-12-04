<?php

use App\Controllers\WebhookController;

// publica, la clave de la ruta identifica la credencial; el estado se confirma consultando a la pasarela
$app->post('/webhooks/{pasarela:[a-z]+}/{clave:[a-f0-9]{32}}', [WebhookController::class, 'recibir']);
