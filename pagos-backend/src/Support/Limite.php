<?php

namespace App\Support;

use Illuminate\Database\Capsule\Manager as Capsule;

class Limite
{
    // suma un intento y rechaza si se pasa del maximo
    public static function golpe(string $tipo, string $valor, int $max, int $segundos): void
    {
        if (self::sumar($tipo, $valor, $segundos) > $max) {
            throw new ApiError('Demasiados intentos, espera unos minutos e inténtalo de nuevo', 429);
        }
    }

    // rechaza si ya se alcanzo el maximo, sin sumar
    public static function revisar(string $tipo, string $valor, int $max, int $segundos): void
    {
        $fila = Capsule::connection()->selectOne(
            'SELECT N_CONTEO FROM T_LIMITES WHERE C_CLAVE = ? AND D_INICIO >= NOW() - INTERVAL ? SECOND',
            [self::clave($tipo, $valor), $segundos]
        );

        if ($fila && (int) $fila->N_CONTEO >= $max) {
            throw new ApiError('Demasiados intentos, espera unos minutos e inténtalo de nuevo', 429);
        }
    }

    public static function sumar(string $tipo, string $valor, int $segundos): int
    {
        $clave = self::clave($tipo, $valor);
        $db = Capsule::connection();

        // N_CONTEO se evalua antes de mover D_INICIO
        $db->statement(
            'INSERT INTO T_LIMITES (C_CLAVE, N_CONTEO, D_INICIO) VALUES (?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                N_CONTEO = IF(D_INICIO < NOW() - INTERVAL ? SECOND, 1, N_CONTEO + 1),
                D_INICIO = IF(D_INICIO < NOW() - INTERVAL ? SECOND, NOW(), D_INICIO)',
            [$clave, $segundos, $segundos]
        );

        if (random_int(1, 100) === 1) {
            $db->delete('DELETE FROM T_LIMITES WHERE D_INICIO < NOW() - INTERVAL 1 DAY');
        }

        return (int) $db->selectOne('SELECT N_CONTEO FROM T_LIMITES WHERE C_CLAVE = ?', [$clave])->N_CONTEO;
    }

    private static function clave(string $tipo, string $valor): string
    {
        return hash('sha256', "$tipo:$valor");
    }
}
