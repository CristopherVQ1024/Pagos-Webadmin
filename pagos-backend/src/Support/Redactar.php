<?php

namespace App\Support;

class Redactar
{
    private const PATRONES = [
        '/Authorization:\s*((Bearer|Basic)\s+)?\S+/i',
        '/Basic\s+\S+/',
        '/Bearer\s+\S+/',
        '/\bsk_(test|live)_\w+/',
        '/\bpk_live_\w+/',
        '/\beyJ[\w-]+\.[\w-]+\.[\w-]*/',
    ];

    public static function texto(string $texto): string
    {
        return preg_replace(self::PATRONES, '[oculto]', $texto) ?? '[oculto]';
    }
}
