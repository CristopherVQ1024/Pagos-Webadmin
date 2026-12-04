<?php

// Niubiz falso para las pruebas, se levanta con php -S y guarda su estado en FAKE_ESTADO
$estado = getenv('FAKE_ESTADO');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$metodo = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input'), true) ?: [];
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$bloqueo = fopen("$estado.lock", 'c');
flock($bloqueo, LOCK_EX);
$db = is_file($estado) ? json_decode(file_get_contents($estado), true) : ['llamadas' => [], 'tokens' => [], 'sesiones' => [], 'autorizaciones' => []];

$responder = function (int $code, array|string $data, string $tipo = 'application/json') use (&$db, $estado, $metodo, $path, $body, $auth, $bloqueo) {
    $db['llamadas'][] = ['metodo' => $metodo, 'path' => $path, 'body' => $body, 'auth' => $auth];
    file_put_contents($estado, json_encode($db));
    flock($bloqueo, LOCK_UN);
    http_response_code($code);
    header("Content-Type: $tipo");
    echo is_array($data) ? json_encode($data) : $data;
    exit;
};

$fallo = fn(string $mensaje, array $extra = []) => $responder(400, ['errorCode' => 400, 'errorMessage' => $mensaje, 'data' => (object) $extra]);

// cada token de acceso sirve una sola vez, como el real
$usarToken = function () use (&$db, $auth, $responder) {
    if (!isset($db['tokens'][$auth])) {
        $responder(401, 'Unauthorized access', 'text/plain');
    }

    if ($db['tokens'][$auth] === 'usado') {
        $responder(400, ['errorCode' => 400, 'errorMessage' => 'Token has been used before', 'data' => new stdClass()]);
    }

    $db['tokens'][$auth] = 'usado';
};

if ($path === '/api.security/v1/security' && $metodo === 'GET') {
    $credencial = base64_decode(substr($auth, 6)) ?: '';

    if ($credencial === 'user@caida.com:clave-niubiz-secreta-1') {
        $responder(500, '', 'text/plain');
    }

    if ($credencial !== 'user@bueno.com:clave-niubiz-secreta-1') {
        $responder(401, 'Unauthorized access', 'text/plain');
    }

    $token = 'eyJ.' . bin2hex(random_bytes(12)) . '.firma';
    $db['tokens'][$token] = 'nuevo';
    $responder(201, $token, 'text/plain');
}

if (preg_match('#^/api\.ecommerce/v2/ecommerce/token/session/(\w+)$#', $path, $m) && $metodo === 'POST') {
    $usarToken();

    if (!in_array($m[1], ['456879852', '456879853'], true)) {
        $fallo("Merchant {$m[1]} not found.");
    }

    if (!isset($body['amount']) || !is_numeric($body['amount'])) {
        $fallo('amount is not valid.');
    }

    $clave = bin2hex(random_bytes(32));
    $db['sesiones'][$clave] = ['merchant' => $m[1], 'amount' => $body['amount'], 'antifraud' => $body['antifraud'] ?? null];
    $responder(200, ['sessionKey' => $clave, 'expirationTime' => (time() + 900) * 1000]);
}

if (preg_match('#^/api\.authorization/v3/authorization/ecommerce/(\w+)$#', $path, $m) && $metodo === 'POST') {
    $usarToken();
    $orden = $body['order'] ?? [];
    $monto = number_format((float) ($orden['amount'] ?? 0), 2, '.', '');
    $moneda = $orden['currency'] ?? 'PEN';
    $tokenId = (string) ($orden['tokenId'] ?? '');

    if ($tokenId === 'tt-lento') {
        file_put_contents($estado, json_encode($db));
        flock($bloqueo, LOCK_UN);
        sleep((int) (getenv('FAKE_ESPERA') ?: 4));
        flock($bloqueo, LOCK_EX);
        $db = json_decode(file_get_contents($estado), true);
        $responder(504, '', 'text/plain');
    }

    $mapa = ['TRANSACTION_ID' => '99' . random_int(10000000000000, 99999999999999), 'CARD' => '455170******8329', 'BRAND' => 'visa', 'AMOUNT' => $monto, 'MERCHANT' => $m[1]];

    if ($tokenId === 'tt-rechazado') {
        $responder(400, ['errorCode' => 400, 'errorMessage' => 'Not Authorized', 'header' => ['ecoreTransactionUUID' => bin2hex(random_bytes(8))], 'data' => $mapa + ['ACTION_CODE' => '129', 'ACTION_DESCRIPTION' => 'Tarjeta no operativa', 'STATUS' => 'Not Authorized']]);
    }

    if (!in_array($tokenId, ['tt-aprobado', 'tt-otromonto'], true)) {
        $fallo('Token id does not exist', ['AMOUNT' => $monto, 'MERCHANT' => $m[1]]);
    }

    $autorizado = $tokenId === 'tt-otromonto' ? (float) $monto - 0.01 : (float) $monto;
    $codigo = substr(bin2hex(random_bytes(3)), 0, 6);
    $db['autorizaciones'][] = ['merchant' => $m[1], 'order' => $orden];
    $responder(200, [
        'header' => ['ecoreTransactionUUID' => bin2hex(random_bytes(8)), 'millis' => 120],
        'fulfillment' => ['channel' => 'web', 'merchantId' => $m[1], 'captureType' => 'manual', 'countable' => true],
        'order' => ['tokenId' => $tokenId, 'purchaseNumber' => (string) ($orden['purchaseNumber'] ?? ''), 'amount' => (float) $monto, 'currency' => $moneda, 'authorizedAmount' => $autorizado, 'authorizationCode' => $codigo, 'actionCode' => '000', 'transactionId' => $mapa['TRANSACTION_ID']],
        'dataMap' => $mapa + ['ACTION_CODE' => '000', 'ACTION_DESCRIPTION' => 'Aprobado y completado con exito', 'STATUS' => 'Authorized', 'AUTHORIZATION_CODE' => $codigo],
    ]);
}

$responder(404, ['errorMessage' => "Ruta falsa no definida: $metodo $path"]);
