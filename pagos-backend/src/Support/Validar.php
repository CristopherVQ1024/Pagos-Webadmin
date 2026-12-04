<?php

namespace App\Support;

class Validar
{
    public static function texto(array $b, string $clave, string $nombre, int $max, bool $obligatorio = false): ?string
    {
        if (isset($b[$clave]) && !is_scalar($b[$clave])) {
            throw new ApiError("$nombre no es válido");
        }

        $valor = textOf($b, $clave);

        if ($valor === '') {
            if ($obligatorio) {
                throw new ApiError("Falta $nombre");
            }

            return null;
        }

        if (mb_strlen($valor) > $max) {
            throw new ApiError("$nombre admite hasta $max caracteres");
        }

        return $valor;
    }

    public static function correo(array $b, string $clave, bool $obligatorio = false): ?string
    {
        $valor = self::texto($b, $clave, 'el correo', 190, $obligatorio);

        if ($valor !== null && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
            throw new ApiError('El correo no es válido');
        }

        return $valor === null ? null : mb_strtolower($valor);
    }

    public static function id(array $b, string $clave, string $nombre): ?int
    {
        $valor = self::texto($b, $clave, $nombre, 10);

        if ($valor !== null && !preg_match('/^[1-9]\d*$/D', $valor)) {
            throw new ApiError("$nombre no es válido");
        }

        return $valor === null ? null : (int) $valor;
    }

    public static function opcion(array $b, string $clave, string $nombre, array $opciones, ?string $defecto = null): string
    {
        $valor = self::texto($b, $clave, $nombre, 60, $defecto === null) ?? $defecto;

        if (!in_array($valor, $opciones, true)) {
            throw new ApiError("$nombre debe ser uno de: " . implode(', ', $opciones));
        }

        return $valor;
    }

    // lista de objetos con un tope de elementos
    public static function lista(array $b, string $clave, string $nombre, int $max): array
    {
        $valor = $b[$clave] ?? [];

        if (!is_array($valor) || !array_is_list($valor) || count($valor) > $max || array_filter($valor, fn($i) => !is_array($i))) {
            throw new ApiError("$nombre no es válido o supera los $max elementos");
        }

        return $valor;
    }

    // limite y cursor de las listas
    public static function pagina(array $q): array
    {
        return [min(max((int) textOf($q, 'limit') ?: 50, 1), 200), max((int) textOf($q, 'antes_de'), 0)];
    }

    // patron para buscar un texto literal con like
    public static function like(string $texto): string
    {
        return '%' . addcslashes($texto, '%_\\') . '%';
    }

    // monto entero en centimos, llega como entero o como texto de digitos
    public static function centimos(array $b, string $clave, int $min, int $max): int
    {
        $valor = $b[$clave] ?? null;

        if (is_int($valor)) {
            $monto = $valor;
        } elseif (is_string($valor) && preg_match('/^\d{1,9}$/D', trim($valor))) {
            $monto = (int) trim($valor);
        } else {
            throw new ApiError('El monto no es válido, envíalo en céntimos como número entero');
        }

        if ($monto < $min || $monto > $max) {
            throw new ApiError("El monto debe estar entre $min y $max céntimos");
        }

        return $monto;
    }

    public static function moneda(array $b, string $clave): string
    {
        return self::opcion($b, $clave, 'la moneda', ['PEN', 'USD']);
    }

    // las claves no se recortan, bcrypt solo lee hasta 72 bytes
    public static function clave(array $b, string $clave, string $nombre = 'la clave', int $min = 10, int $max = 72): string
    {
        $valor = $b[$clave] ?? null;

        if (!is_string($valor) || strlen($valor) < $min || strlen($valor) > $max) {
            throw new ApiError("$nombre debe tener entre $min y $max caracteres");
        }

        return $valor;
    }

    public static function ruc(array $b, string $clave): ?string
    {
        $valor = self::texto($b, $clave, 'el RUC', 11);

        if ($valor !== null && !preg_match('/^\d{11}$/D', $valor)) {
            throw new ApiError('El RUC tiene 11 dígitos');
        }

        return $valor;
    }

    // lista de textos cortos con un tope de elementos
    public static function listaTextos(array $b, string $clave, string $nombre, int $max, int $largo = 60): array
    {
        $valor = $b[$clave] ?? [];

        if (!is_array($valor) || !array_is_list($valor) || count($valor) > $max) {
            throw new ApiError("$nombre no es válido o supera los $max elementos");
        }

        foreach ($valor as $item) {
            if (!is_string($item) || trim($item) === '' || mb_strlen($item) > $largo) {
                throw new ApiError("$nombre no es válido");
            }
        }

        return array_map('trim', $valor);
    }
}
