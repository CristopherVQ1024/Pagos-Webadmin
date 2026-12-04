<?php

namespace App\Services;

use Illuminate\Database\Capsule\Manager as Capsule;

class AuditoriaService
{
    // el detalle lleva nombres de campos, nunca valores de llaves
    public static function registrar(int $idEmpresa, ?int $idUsuario, string $accion, array $detalle = [], ?string $ip = null): void
    {
        Capsule::table('T_AUDITORIA')->insert([
            'ID_EMPRESA' => $idEmpresa,
            'ID_USUARIO' => $idUsuario,
            'C_ACCION' => $accion,
            'C_DETALLE' => $detalle ? json_encode($detalle, JSON_UNESCAPED_UNICODE) : null,
            'C_IP' => $ip !== null && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
        ]);
    }
}
