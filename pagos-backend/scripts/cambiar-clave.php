<?php

// uso php scripts/cambiar-clave.php correo, la clave nueva se lee por stdin
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/Helpers/response.php';

use App\Config\Database;
use App\Models\Usuario;
use App\Services\AuditoriaService;
use App\Support\ApiError;
use App\Support\Validar;
use Dotenv\Dotenv;

$correo = mb_strtolower(trim($argv[1] ?? ''));

if ($correo === '') {
    fwrite(STDERR, "uso: php scripts/cambiar-clave.php correo\n");
    exit(1);
}

Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Lima');
Database::connect();

$usuario = Usuario::where('C_EMAIL', $correo)->first();

if (!$usuario) {
    fwrite(STDERR, "No existe un usuario con ese correo\n");
    exit(1);
}

$clave = rtrim((string) fgets(STDIN), "\r\n");

try {
    Validar::clave(['clave' => $clave], 'clave', 'La clave');
} catch (ApiError $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$usuario->update(['C_CLAVE_HASH' => password_hash($clave, PASSWORD_DEFAULT)]);
AuditoriaService::registrar((int) $usuario->ID_EMPRESA, (int) $usuario->ID, 'clave_cambiada_consola');
echo "Clave actualizada\n";
