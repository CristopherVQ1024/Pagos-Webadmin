<?php

namespace App\Services;

use App\Models\Credencial;
use App\Services\Pasarelas\Catalogo;

class DisponibilidadService
{
    // pasarelas conectadas y activas que cobran esa moneda, con su monto minimo si se pide
    public static function pasarelas(int $idEmpresa, string $ambiente, string $moneda, int $monto, ?array $permitidas, bool $conMinimo = true): array
    {
        $credenciales = Credencial::where('ID_EMPRESA', $idEmpresa)
            ->where('C_AMBIENTE', $ambiente)
            ->where('F_STATUS', 1)
            ->where('F_ACTIVA', 1)
            ->where('C_VALIDACION', 'valida')
            ->whereNotNull('C_SECRETO')
            ->get()
            ->keyBy('C_PASARELA');
        $disponibles = [];

        foreach (Catalogo::todas() as $id => $pasarela) {
            $credencial = $credenciales->get($id);

            if ($credencial === null || ($permitidas !== null && !in_array($id, $permitidas, true))) {
                continue;
            }

            if (!in_array($moneda, $pasarela->monedas($credencial->C_PUBLICO ?? []), true)) {
                continue;
            }

            if ($conMinimo && $monto < ($pasarela->capacidades()['minimos'][$moneda] ?? 0)) {
                continue;
            }

            $disponibles[$id] = ['pasarela' => $pasarela, 'credencial' => $credencial];
        }

        return $disponibles;
    }

    public static function minimo(int $idEmpresa, string $ambiente, string $moneda, ?array $permitidas): ?int
    {
        $minimos = array_map(
            fn(array $d) => $d['pasarela']->capacidades()['minimos'][$moneda] ?? 0,
            self::pasarelas($idEmpresa, $ambiente, $moneda, 0, $permitidas, false)
        );

        return $minimos ? min($minimos) : null;
    }
}
