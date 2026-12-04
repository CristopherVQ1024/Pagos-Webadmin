<?php

namespace App\Support;

class Cifrado
{
    private const PREFIJO = 'v1:';

    public static function llave(): string
    {
        $llave = base64_decode((string) ($_ENV['PAGOS_LLAVE_CIFRADO'] ?? ''), true);

        if ($llave === false || strlen($llave) !== 32) {
            throw new \RuntimeException('PAGOS_LLAVE_CIFRADO debe ser una llave de 32 bytes en base64');
        }

        return $llave;
    }

    public static function cifrar(array $datos, string $contexto): string
    {
        $nonce = random_bytes(12);
        $cifrado = openssl_encrypt(json_encode($datos, JSON_UNESCAPED_UNICODE), 'aes-256-gcm', self::llave(), OPENSSL_RAW_DATA, $nonce, $tag, $contexto, 16);

        if ($cifrado === false) {
            throw new \RuntimeException('No se pudo cifrar');
        }

        return self::PREFIJO . base64_encode($nonce . $tag . $cifrado);
    }

    public static function descifrar(string $sobre, string $contexto): array
    {
        $crudo = str_starts_with($sobre, self::PREFIJO) ? base64_decode(substr($sobre, strlen(self::PREFIJO)), true) : false;

        if ($crudo === false || strlen($crudo) < 28) {
            throw new \RuntimeException('No se pudo descifrar');
        }

        $datos = openssl_decrypt(substr($crudo, 28), 'aes-256-gcm', self::llave(), OPENSSL_RAW_DATA, substr($crudo, 0, 12), substr($crudo, 12, 16), $contexto);
        $arreglo = $datos === false ? null : json_decode($datos, true);

        if (!is_array($arreglo)) {
            throw new \RuntimeException('No se pudo descifrar');
        }

        return $arreglo;
    }

    public static function contexto(int $idEmpresa, string $pasarela, string $ambiente): string
    {
        return "credencial:$idEmpresa:$pasarela:$ambiente";
    }

    public static function pista(string $texto): string
    {
        if (mb_strlen($texto) >= 16) {
            return mb_substr($texto, 0, 8) . '••••' . mb_substr($texto, -4);
        }

        return '••••' . mb_substr($texto, -2);
    }
}
