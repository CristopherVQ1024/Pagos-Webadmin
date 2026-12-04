<?php

// uso scripts/dev.sh probar, no necesita base de datos
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/Helpers/response.php';
require __DIR__ . '/ayudas.php';

use App\Support\ApiError;
use App\Support\Cifrado;
use App\Support\Redactar;
use App\Support\Validar;

$_ENV['PAGOS_LLAVE_CIFRADO'] = base64_encode(random_bytes(32));

function lanza(callable $f, string $clase = \RuntimeException::class): bool
{
    try {
        $f();
    } catch (\Throwable $e) {
        return $e instanceof $clase;
    }

    return false;
}

echo "\ncifrado\n";
$datos = ['llave_secreta' => 'sk_test_abcdef123456', 'otro' => 'ñandú'];
$contexto = Cifrado::contexto(7, 'culqi', 'pruebas');
$sobre = Cifrado::cifrar($datos, $contexto);
check('ida y vuelta', Cifrado::descifrar($sobre, $contexto) === $datos);
check('el sobre lleva version y no el texto plano', str_starts_with($sobre, 'v1:') && !str_contains($sobre, 'sk_test') && !str_contains(base64_decode(substr($sobre, 3)), 'sk_test'));
check('el nonce cambia con el mismo texto', Cifrado::cifrar($datos, $contexto) !== $sobre);
check('otro contexto falla', lanza(fn() => Cifrado::descifrar($sobre, Cifrado::contexto(8, 'culqi', 'pruebas'))));
check('otro ambiente falla', lanza(fn() => Cifrado::descifrar($sobre, Cifrado::contexto(7, 'culqi', 'produccion'))));
$crudo = base64_decode(substr($sobre, 3));
foreach (['nonce' => 3, 'tag' => 15, 'cuerpo' => strlen($crudo) - 2] as $parte => $pos) {
    $roto = $crudo;
    $roto[$pos] = chr(ord($roto[$pos]) ^ 1);
    check("manipular el $parte falla", lanza(fn() => Cifrado::descifrar('v1:' . base64_encode($roto), $contexto)));
}
check('sobre truncado falla', lanza(fn() => Cifrado::descifrar('v1:' . base64_encode(substr($crudo, 0, 20)), $contexto)));
check('sobre sin version falla', lanza(fn() => Cifrado::descifrar(substr($sobre, 3), $contexto)));
check('basura falla', lanza(fn() => Cifrado::descifrar('v1:@@@', $contexto)));
$mensaje = '';
try {
    Cifrado::descifrar($sobre, 'otro');
} catch (\RuntimeException $e) {
    $mensaje = $e->getMessage();
}
check('el error no revela datos', $mensaje === 'No se pudo descifrar');
$guardada = $_ENV['PAGOS_LLAVE_CIFRADO'];
$_ENV['PAGOS_LLAVE_CIFRADO'] = base64_encode(random_bytes(32));
check('otra llave falla', lanza(fn() => Cifrado::descifrar($sobre, $contexto)));
$_ENV['PAGOS_LLAVE_CIFRADO'] = base64_encode('llave-corta');
check('llave corta se rechaza', lanza(fn() => Cifrado::llave()));
$_ENV['PAGOS_LLAVE_CIFRADO'] = '';
check('llave vacia se rechaza', lanza(fn() => Cifrado::llave()));
$_ENV['PAGOS_LLAVE_CIFRADO'] = '%%%no-es-base64%%%';
check('llave que no es base64 se rechaza', lanza(fn() => Cifrado::llave()));
$_ENV['PAGOS_LLAVE_CIFRADO'] = $guardada;
check('pista de un texto largo', Cifrado::pista('sk_test_abcdef123456') === 'sk_test_••••3456', Cifrado::pista('sk_test_abcdef123456'));
check('pista de un texto corto', Cifrado::pista('abc12345') === '••••45', Cifrado::pista('abc12345'));

echo "\nredactar\n";
$sucio = 'fallo con sk_test_AbC123xyz y sk_live_Zz99aa11 pk_live_Qq11ww22 Authorization: Bearer abc.def Basic dXNlcjpjbGF2ZQ== eyJhbGciOiJIUzI1NiJ9.eyJpZCI6MX0.firma_larga';
$limpio = Redactar::texto($sucio);
foreach (['AbC123xyz', 'Zz99aa11', 'Qq11ww22', 'abc.def', 'dXNlcjpjbGF2ZQ', 'eyJhbGci', 'firma_larga'] as $secreto) {
    check("redactar oculta $secreto", !str_contains($limpio, $secreto), $limpio);
}
check('redactar conserva el resto', str_starts_with($limpio, 'fallo con'), $limpio);
check('pk_test no es secreta y se conserva', Redactar::texto('pk_test_abc12345') === 'pk_test_abc12345');

echo "\nvalidar\n";
check('centimos acepta un entero', Validar::centimos(['m' => 15050], 'm', 100, 10000000) === 15050);
check('centimos acepta texto de digitos', Validar::centimos(['m' => '15050'], 'm', 100, 10000000) === 15050);
foreach (['decimal' => 150.5, 'texto con punto' => '150.50', 'texto con coma' => '150,50', 'cero' => 0, 'negativo' => -1, 'bajo el minimo' => 99, 'sobre el maximo' => 10000001, 'arreglo' => [100], 'nulo' => null, 'booleano' => true, 'exponente' => '1e3', 'vacio' => '', 'con espacios' => '15 0'] as $nombre => $valor) {
    check("centimos rechaza $nombre", lanza(fn() => Validar::centimos(['m' => $valor], 'm', 100, 10000000), ApiError::class));
}
check('centimos sin la clave se rechaza', lanza(fn() => Validar::centimos([], 'm', 100, 10000000), ApiError::class));
check('moneda PEN', Validar::moneda(['m' => 'PEN'], 'm') === 'PEN');
check('moneda EUR se rechaza', lanza(fn() => Validar::moneda(['m' => 'EUR'], 'm'), ApiError::class));
check('moneda en arreglo se rechaza', lanza(fn() => Validar::moneda(['m' => ['PEN']], 'm'), ApiError::class));
check('clave de 10 bytes', Validar::clave(['c' => '1234567890'], 'c') === '1234567890');
check('clave con espacios no se recorta', Validar::clave(['c' => ' 12345678 '], 'c') === ' 12345678 ');
foreach (['9 bytes' => '123456789', '73 bytes' => str_repeat('a', 73), 'arreglo' => ['1234567890'], 'entero' => 1234567890, 'nulo' => null] as $nombre => $valor) {
    check("clave rechaza $nombre", lanza(fn() => Validar::clave(['c' => $valor], 'c'), ApiError::class));
}
check('clave de 72 bytes', strlen(Validar::clave(['c' => str_repeat('a', 72)], 'c')) === 72);
check('ruc de 11 digitos', Validar::ruc(['r' => '20123456789'], 'r') === '20123456789');
check('ruc vacio es nulo', Validar::ruc(['r' => ''], 'r') === null);
check('ruc corto se rechaza', lanza(fn() => Validar::ruc(['r' => '2012345678'], 'r'), ApiError::class));
check('lista de textos', Validar::listaTextos(['p' => ['culqi', ' niubiz ']], 'p', 'las pasarelas', 5) === ['culqi', 'niubiz']);
check('lista de textos rechaza objetos y excesos', lanza(fn() => Validar::listaTextos(['p' => [['x']]], 'p', 'las pasarelas', 5), ApiError::class) && lanza(fn() => Validar::listaTextos(['p' => ['a', 'b', 'c']], 'p', 'las pasarelas', 2), ApiError::class) && lanza(fn() => Validar::listaTextos(['p' => ['a' => 'b']], 'p', 'las pasarelas', 2), ApiError::class));
check('correo en minuscula', Validar::correo(['c' => ' Ana@Correo.COM '], 'c', true) === 'ana@correo.com');
check('correo invalido', lanza(fn() => Validar::correo(['c' => 'ana'], 'c', true), ApiError::class));
check('like escapa comodines', Validar::like('50%_x') === '%50\\%\\_x%');
check('pagina limita', Validar::pagina(['limit' => '9999', 'antes_de' => '-5']) === [200, 0]);

foreach (['pasarelas', 'culqi', 'niubiz', 'paypal'] as $archivo) {
    require __DIR__ . "/unidad/$archivo.php";
}

echo "\n$ok ok, $fail fallos\n";
exit($fail ? 1 : 0);
