<?php

// Culqi falso para las pruebas, se levanta con php -S y guarda su estado en FAKE_ESTADO
$estado = getenv('FAKE_ESTADO');
$path = preg_replace('#^/v2#', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$metodo = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input'), true) ?: [];
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$bloqueo = fopen("$estado.lock", 'c');
flock($bloqueo, LOCK_EX);
$db = is_file($estado) ? json_decode(file_get_contents($estado), true) : ['llamadas' => [], 'cargos' => [], 'devoluciones' => []];

$responder = function (int $code, array $data) use (&$db, $estado, $metodo, $path, $body, $auth, $bloqueo) {
    $db['llamadas'][] = ['metodo' => $metodo, 'path' => $path, 'query' => $_GET, 'body' => $body, 'auth' => $auth];
    file_put_contents($estado, json_encode($db));
    flock($bloqueo, LOCK_UN);
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
};

$error = fn(int $code, string $tipo, string $mensaje, array $extra = []) => $responder($code, ['object' => 'error', 'type' => $tipo, 'merchant_message' => $mensaje] + $extra);

if (!preg_match('/^Bearer sk_(test|live)_(\w+)$/', $auth, $m)) {
    $error(401, 'authentication_error', 'No ingresaste una llave de autenticación válida.', ['code' => 'DNGA0019']);
}

if (str_starts_with($m[2], 'caida')) {
    $error(500, 'api_error', 'Error temporal del servidor');
}

if (!str_starts_with($m[2], 'bueno')) {
    $error(401, 'authentication_error', 'La llave secreta no es válida.', ['code' => 'DNGA0019']);
}

$cargo = function (array $b, string $id): array {
    $monto = (int) $b['amount'];

    return [
        'duplicated' => false, 'object' => 'charge', 'id' => $id, 'creation_date' => time() * 1000, 'amount' => $monto, 'amount_refunded' => 0, 'current_amount' => $monto,
        'currency_code' => $b['currency_code'], 'email' => $b['email'], 'description' => $b['description'] ?? null,
        'source' => ['object' => 'token', 'id' => $b['source_id'], 'type' => 'card', 'card_number' => '411111******1111', 'last_four' => '1111', 'iin' => ['object' => 'iin', 'bin' => '411111', 'card_brand' => 'Visa', 'card_type' => 'credito']],
        'outcome' => ['type' => 'venta_exitosa', 'code' => 'AUT0000', 'merchant_message' => 'La operación de venta ha sido autorizada exitosamente', 'user_message' => 'Su compra ha sido exitosa.'],
        'reference_code' => (string) random_int(1000000000, 9999999999), 'authorization_code' => substr(bin2hex(random_bytes(4)), 0, 6), 'metadata' => $b['metadata'] ?? [], 'capture' => true, 'paid' => false, 'operations' => [],
    ];
};

if ($path === '/events' && $metodo === 'GET') {
    $responder(200, ['data' => [], 'total' => 0, 'current' => 0]);
}

if ($path === '/charges' && $metodo === 'POST') {
    $token = (string) ($body['source_id'] ?? '');
    $id = 'chr_test_' . substr(bin2hex(random_bytes(8)), 0, 16);

    if ($token === 'tkn_test_lento') {
        $db['cargos'][$id] = $cargo($body, $id);
        file_put_contents($estado, json_encode($db));
        flock($bloqueo, LOCK_UN);
        sleep((int) (getenv('FAKE_ESPERA') ?: 4));
        flock($bloqueo, LOCK_EX);
        $db = json_decode(file_get_contents($estado), true);
        $error(500, 'api_error', 'Tiempo agotado');
    }

    if ($token === 'tkn_test_rechazado') {
        $error(402, 'card_error', 'Fondos insuficientes.', ['charge_id' => $id, 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'user_message' => 'Su tarjeta no tiene fondos suficientes.']);
    }

    if ($token === 'tkn_test_3ds' && empty($body['authentication_3DS'])) {
        $responder(200, ['user_message' => 'El usuario necesita autenticarse', 'action_code' => 'REVIEW']);
    }

    if (in_array($token, ['tkn_test_aprobado', 'tkn_test_3ds', 'tkn_test_otromonto'], true)) {
        $nuevo = $cargo($token === 'tkn_test_otromonto' ? array_replace($body, ['amount' => (int) $body['amount'] - 1]) : $body, $id);
        $db['cargos'][$id] = $nuevo;
        $responder(201, $nuevo);
    }

    $error(422, 'parameter_error', "El campo 'source_id' es inválido.", ['code' => 'invalid_token_id', 'param' => 'source_id']);
}

if (preg_match('#^/charges/(chr_test_\w+)$#', $path, $c) && $metodo === 'GET') {
    isset($db['cargos'][$c[1]]) ? $responder(200, $db['cargos'][$c[1]]) : $error(404, 'resource_error', 'El cargo no existe.');
}

if ($path === '/refunds' && $metodo === 'POST') {
    $original = $db['cargos'][$body['charge_id'] ?? ''] ?? null;

    if ($original === null) {
        $error(422, 'parameter_error', 'El cargo no existe.', ['param' => 'charge_id']);
    }

    $id = 'ref_test_' . substr(bin2hex(random_bytes(8)), 0, 16);
    $db['devoluciones'][$id] = $body;
    $responder(201, ['object' => 'refund', 'id' => $id, 'charge_id' => $body['charge_id'], 'creation_date' => time() * 1000, 'amount' => (int) $body['amount'], 'reason' => 'Devolución solicitada por el comercio', 'status' => 'Completa']);
}

$error(404, 'resource_error', "Ruta falsa no definida: $metodo $path");
