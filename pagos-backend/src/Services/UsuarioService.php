<?php

namespace App\Services;

use App\Models\Usuario;
use App\Support\ApiError;
use App\Support\Validar;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\UniqueConstraintViolationException;

class UsuarioService
{
    private const ROLES = ['admin', 'operador'];

    public function listar(int $idEmpresa, array $q): array
    {
        [$limite, $antes] = Validar::pagina($q);

        return Usuario::where('ID_EMPRESA', $idEmpresa)
            ->when($antes > 0, fn($b) => $b->where('ID', '<', $antes))
            ->orderByDesc('ID')->limit($limite)->get()
            ->map(fn(Usuario $u) => $this->formato($u))->all();
    }

    public function crear(int $idEmpresa, int $idActor, array $b, string $ip): array
    {
        $correo = Validar::correo($b, 'correo', true);
        $nombre = Validar::texto($b, 'nombre', 'el nombre', 150, true);
        $rol = Validar::opcion($b, 'rol', 'el rol', self::ROLES);
        $clave = Validar::clave($b, 'clave');

        try {
            $usuario = Usuario::create([
                'ID_EMPRESA' => $idEmpresa,
                'C_EMAIL' => $correo,
                'C_CLAVE_HASH' => password_hash($clave, PASSWORD_DEFAULT),
                'C_NOMBRE' => $nombre,
                'C_ROL' => $rol,
            ])->refresh();
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('Ya existe una cuenta con ese correo', 409);
        }

        AuditoriaService::registrar($idEmpresa, $idActor, 'usuario_creado', ['usuario' => $usuario->ID, 'rol' => $rol], $ip);

        return $this->formato($usuario);
    }

    public function actualizar(int $idEmpresa, int $idActor, int $id, array $b, string $ip): array
    {
        $cambios = [];

        if (array_key_exists('nombre', $b)) {
            $cambios['C_NOMBRE'] = Validar::texto($b, 'nombre', 'el nombre', 150, true);
        }

        if (array_key_exists('rol', $b)) {
            $cambios['C_ROL'] = Validar::opcion($b, 'rol', 'el rol', self::ROLES);
        }

        if (array_key_exists('clave', $b)) {
            if ($id === $idActor) {
                throw new ApiError('Cambia tu propia clave desde tu cuenta');
            }

            $cambios['C_CLAVE_HASH'] = password_hash(Validar::clave($b, 'clave'), PASSWORD_DEFAULT);
        }

        $usuario = Capsule::connection()->transaction(function () use ($idEmpresa, $idActor, $id, $cambios) {
            $admins = $this->bloquearAdmins($idEmpresa);
            $usuario = $this->activo($idEmpresa, $id, true);

            if (isset($cambios['C_ROL']) && $cambios['C_ROL'] !== $usuario->C_ROL) {
                if ($id === $idActor) {
                    throw new ApiError('No puedes cambiar tu propio rol', 403);
                }

                $this->quedaOtroAdmin($admins, $id);
            }

            if ($cambios) {
                $usuario->update($cambios);
            }

            return $usuario->refresh();
        });

        AuditoriaService::registrar($idEmpresa, $idActor, 'usuario_actualizado', ['usuario' => $id, 'campos' => array_keys($cambios)], $ip);

        return $this->formato($usuario);
    }

    public function desactivar(int $idEmpresa, int $idActor, int $id, string $ip): void
    {
        if ($id === $idActor) {
            throw new ApiError('No puedes desactivar tu propio usuario', 403);
        }

        Capsule::connection()->transaction(function () use ($idEmpresa, $id) {
            $admins = $this->bloquearAdmins($idEmpresa);
            $usuario = $this->activo($idEmpresa, $id, true);
            $this->quedaOtroAdmin($admins, $id);
            $usuario->update(['F_STATUS' => 0]);
        });

        AuditoriaService::registrar($idEmpresa, $idActor, 'usuario_desactivado', ['usuario' => $id], $ip);
    }

    private function activo(int $idEmpresa, int $id, bool $bloquear = false): Usuario
    {
        $consulta = Usuario::where('ID_EMPRESA', $idEmpresa)->where('F_STATUS', 1);

        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->find($id) ?? throw new ApiError('Usuario no encontrado', 404);
    }

    // todos toman los administradores en el mismo orden para no cruzarse
    private function bloquearAdmins(int $idEmpresa): array
    {
        return array_map('intval', Usuario::where('ID_EMPRESA', $idEmpresa)->where('C_ROL', 'admin')->where('F_STATUS', 1)->orderBy('ID')->lockForUpdate()->pluck('ID')->all());
    }

    // si el objetivo es admin y deja de serlo, debe quedar otro
    private function quedaOtroAdmin(array $admins, int $id): void
    {
        if (in_array($id, $admins, true) && count($admins) < 2) {
            throw new ApiError('La empresa debe conservar al menos un administrador', 409);
        }
    }

    private function formato(Usuario $u): array
    {
        return [
            'id' => $u->ID,
            'correo' => $u->C_EMAIL,
            'nombre' => $u->C_NOMBRE,
            'rol' => $u->C_ROL,
            'activo' => (bool) $u->F_STATUS,
            'ultimo_acceso' => $u->D_ULTIMO_ACCESO,
        ];
    }
}
