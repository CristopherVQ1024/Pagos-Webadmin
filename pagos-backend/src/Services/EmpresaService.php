<?php

namespace App\Services;

use App\Models\Empresa;
use App\Support\ApiError;
use App\Support\Validar;
use Illuminate\Database\Capsule\Manager as Capsule;

class EmpresaService
{
    public function ver(int $idEmpresa): array
    {
        return $this->formato($this->propia($idEmpresa));
    }

    public function actualizar(int $idEmpresa, int $idActor, array $b, string $ip): array
    {
        $empresa = $this->propia($idEmpresa);
        $cambios = [];

        if (array_key_exists('nombre', $b)) {
            $cambios['C_NOMBRE'] = Validar::texto($b, 'nombre', 'el nombre de la empresa', 150, true);
        }

        if (array_key_exists('ruc', $b)) {
            $cambios['C_RUC'] = Validar::ruc($b, 'ruc');
        }

        if (array_key_exists('correo', $b)) {
            $cambios['C_CORREO'] = Validar::correo($b, 'correo');
        }

        if ($cambios) {
            $empresa->update($cambios);
            AuditoriaService::registrar($idEmpresa, $idActor, 'empresa_actualizada', ['campos' => array_keys($cambios)], $ip);
        }

        return $this->formato($empresa->refresh());
    }

    public function cambiarAmbiente(int $idEmpresa, int $idActor, array $b, string $ip): array
    {
        $ambiente = Validar::opcion($b, 'ambiente', 'el ambiente', ['pruebas', 'produccion']);
        $empresa = $this->propia($idEmpresa);

        if ($ambiente === 'produccion' && !$this->hayCredencial($idEmpresa, $ambiente)) {
            throw new ApiError('Conecta y valida una pasarela en producción antes de cambiar de ambiente');
        }

        if ($empresa->C_AMBIENTE !== $ambiente) {
            $empresa->update(['C_AMBIENTE' => $ambiente]);
            AuditoriaService::registrar($idEmpresa, $idActor, 'ambiente_cambiado', ['ambiente' => $ambiente], $ip);
        }

        return $this->formato($empresa->refresh());
    }

    public function formato(Empresa $e): array
    {
        return [
            'id' => $e->ID,
            'nombre' => $e->C_NOMBRE,
            'slug' => $e->C_SLUG,
            'ruc' => $e->C_RUC,
            'correo' => $e->C_CORREO,
            'ambiente' => $e->C_AMBIENTE,
        ];
    }

    private function propia(int $idEmpresa): Empresa
    {
        return Empresa::where('F_STATUS', 1)->find($idEmpresa) ?? throw new ApiError('Empresa no encontrada', 404);
    }

    private function hayCredencial(int $idEmpresa, string $ambiente): bool
    {
        return Capsule::table('T_CREDENCIALES')
            ->where('ID_EMPRESA', $idEmpresa)
            ->where('C_AMBIENTE', $ambiente)
            ->where('F_ACTIVA', 1)
            ->where('F_STATUS', 1)
            ->where('C_VALIDACION', 'valida')
            ->whereNotNull('C_SECRETO')
            ->exists();
    }
}
