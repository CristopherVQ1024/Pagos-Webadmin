<?php

use App\Config\Database;
use App\Support\ApiError;
use App\Support\Cifrado;
use App\Support\Redactar;
use Dotenv\Dotenv;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory;

// con php -S los archivos de public se sirven directo
$archivo = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_file($archivo) && !str_ends_with($archivo, '.php')) {
    return false;
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/php.log');
ini_set('zend.exception_ignore_args', '1');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/Helpers/response.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();
$dotenv->required(['DB_DATABASE', 'DB_USERNAME', 'JWT_SECRET', 'PAGOS_LLAVE_CIFRADO', 'PAGOS_URL_PUBLICA', 'API_URL_PUBLICA'])->notEmpty();
$dotenv->required('DB_PASSWORD');
$dotenv->required('PAGOS_MODO')->allowedValues(['simulado', 'real']);

if (strlen($_ENV['JWT_SECRET']) < 32) {
    throw new RuntimeException('JWT_SECRET necesita al menos 32 caracteres');
}

Cifrado::llave();

$debug = ($_ENV['APP_ENV'] ?? 'production') === 'local';
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Lima');

Database::connect();

$app = AppFactory::create();
$app->setBasePath($_ENV['APP_BASE_PATH'] ?? '');

// el ultimo middleware agregado se ejecuta primero
(require __DIR__ . '/../src/Middleware/auth.php')($app);
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

$errores = $app->addErrorMiddleware($debug, false, false);
$errores->setDefaultErrorHandler(function (Request $request, Throwable $e) use ($debug) {
    $status = match (true) {
        $e instanceof ApiError => $e->status,
        $e instanceof HttpException => $e->getCode(),
        default => 500,
    };

    if ($status >= 500) {
        error_log(Redactar::texto(sprintf('%s %s %s %s:%d', $request->getMethod(), $request->getUri()->getPath(), substr($e->getMessage(), 0, 500), $e->getFile(), $e->getLine())));
    }

    $visible = $debug || $e instanceof ApiError || $status < 500;

    return jsonResponse(['status' => false, 'error' => $visible ? $e->getMessage() : 'Error interno'], $status);
});

(require __DIR__ . '/../src/Middleware/cors.php')($app);

$app->get('/ping', fn() => jsonResponse(['status' => true]));

foreach (glob(__DIR__ . '/../src/Routes/*.php') as $rutas) {
    require $rutas;
}

$app->run();
