<?php

// uso scripts/dev.sh probar
// borra y recrea las tablas de la base terminada en _test
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/ayudas.php';

use Dotenv\Dotenv;

$raiz = dirname(__DIR__);
date_default_timezone_set('America/Lima');

// una sola corrida a la vez porque comparten la base de pruebas y los puertos
$cerrojo = fopen(sys_get_temp_dir() . '/pagos-probar.lock', 'c');
if (!flock($cerrojo, LOCK_EX | LOCK_NB)) {
    echo "Hay otra corrida de pruebas en curso, esperando\n";
    flock($cerrojo, LOCK_EX);
}

Dotenv::createImmutable($raiz)->safeLoad();

$base = $_ENV['DB_DATABASE'] . '_test';
$secreto = bin2hex(random_bytes(32));
$llaveCifrado = base64_encode(random_bytes(32));
$puerto = 8099;
$puertoArranque = 8097;
$puertoSimulado = 8098;
$puertoCulqi = 8095;
$puertoNiubiz = 8096;
$secretos = [$secreto, $llaveCifrado, $_ENV['DB_PASSWORD']];

$pdo = new PDO(
    "mysql:host={$_ENV['DB_HOST']};port={$_ENV['DB_PORT']};dbname=$base;charset=utf8mb4",
    $_ENV['DB_USERNAME'],
    $_ENV['DB_PASSWORD'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$vaciar = function () use ($pdo) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabla) {
        $pdo->exec("DROP TABLE `$tabla`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
};
$vaciar();

// el esquema se aplica dos veces para comprobar que se puede repetir
foreach ([1, 2] as $vez) {
    $esquema = $pdo->query(file_get_contents("$raiz/db/schema.sql"));
    while ($esquema->nextRowset()) {
    }
    $esquema = null;
}

$tmp = sys_get_temp_dir() . '/pagos-test-' . bin2hex(random_bytes(6));
mkdir("$tmp/storage", 0700, true);
// vendor se copia porque enlazado cargaria las clases y el storage reales
exec('cp -r ' . implode(' ', array_map(fn($c) => escapeshellarg("$raiz/$c"), ['src', 'public', 'vendor', 'tests/falsos'])) . ' ' . escapeshellarg($tmp));

$env = [
    'APP_ENV' => 'production',
    'APP_BASE_PATH' => '',
    'DB_HOST' => $_ENV['DB_HOST'],
    'DB_PORT' => $_ENV['DB_PORT'],
    'DB_DATABASE' => $base,
    'DB_USERNAME' => $_ENV['DB_USERNAME'],
    'DB_PASSWORD' => $_ENV['DB_PASSWORD'],
    'JWT_SECRET' => $secreto,
    'CORS_ORIGINS' => 'http://localhost:4200',
    'PAGOS_MODO' => 'real',
    'CULQI_API_URL' => "http://127.0.0.1:$puertoCulqi/v2",
    'NIUBIZ_URL_PRUEBAS' => "http://127.0.0.1:$puertoNiubiz",
    'NIUBIZ_URL_PRODUCCION' => "http://127.0.0.1:$puertoNiubiz",
    'PAGOS_HTTP_TIMEOUT' => '2',
    'PAGOS_LLAVE_CIFRADO' => $llaveCifrado,
    'PAGOS_URL_PUBLICA' => 'http://localhost:4200',
    'API_URL_PUBLICA' => "http://127.0.0.1:$puerto",
    'TRUSTED_PROXIES' => '127.0.0.1',
    'PHP_CLI_SERVER_WORKERS' => '4',
] + getenv();

$comando = fn(int $p) => [PHP_BINARY, '-d', 'variables_order=EGPCS', '-d', 'zend.exception_ignore_args=On', '-S', "127.0.0.1:$p", '-t', "$tmp/public", "$tmp/public/index.php"];

$envSimulado = ['PAGOS_MODO' => 'simulado', 'API_URL_PUBLICA' => "http://127.0.0.1:$puertoSimulado"] + $env;
$comandoFalso = fn(int $p, string $archivo) => [PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', "127.0.0.1:$p", "$tmp/falsos/$archivo.php"];
$estadoFalso = fn(string $nombre) => "$tmp/estado-$nombre.json";

$servidores = [
    servidor($comando($puerto), $tmp, $env, $puerto),
    servidor($comando($puertoSimulado), $tmp, $envSimulado, $puertoSimulado),
    servidor($comandoFalso($puertoCulqi, 'culqi'), $tmp, ['FAKE_ESTADO' => $estadoFalso('culqi'), 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv(), $puertoCulqi),
    servidor($comandoFalso($puertoNiubiz, 'niubiz'), $tmp, ['FAKE_ESTADO' => $estadoFalso('niubiz'), 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv(), $puertoNiubiz),
];

register_shutdown_function(function () use (&$servidores, $vaciar, $tmp) {
    global $fail;

    // el log del servidor se muestra aunque una prueba corte la ejecucion
    if (($fail || (error_get_last()['type'] ?? 0) === E_ERROR) && is_file("$tmp/storage/php.log")) {
        echo "\n" . file_get_contents("$tmp/storage/php.log");
    }

    array_map('proc_terminate', $servidores);
    $vaciar();
    exec('rm -rf ' . escapeshellarg($tmp));
});

foreach (['sesion', 'empresa', 'usuarios', 'pasarelas', 'pagos', 'resumen', 'webhooks'] as $caso) {
    echo "\n$caso\n";
    require __DIR__ . "/casos/$caso.php";
}

echo "\n$ok ok, $fail fallos\n";
exit($fail ? 1 : 0);
