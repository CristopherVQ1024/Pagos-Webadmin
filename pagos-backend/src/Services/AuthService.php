<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Usuario;
use App\Support\ApiError;
use App\Support\Limite;
use App\Support\Validar;
use Firebase\JWT\JWT;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\UniqueConstraintViolationException;

class AuthService
{
    // hash fijo para que el tiempo de respuesta no delate si el correo existe
    private const HASH_FALSO = '$2y$12$vFnewPv/DM/9o.4G7fkUTecTMb9dnnPlEmgqf4hwsxq5ijpWAMcM.';
    private const FALLO_LOGIN = 'Correo o clave incorrectos';

    public function registrar(array $b, string $ip): array
    {
        Limite::revisar('registro', $ip, 5, 3600);

        $nombreEmpresa = Validar::texto($b, 'empresa', 'el nombre de la empresa', 150, true);
        $ruc = Validar::ruc($b, 'ruc');
        $nombre = Validar::texto($b, 'nombre', 'tu nombre', 150, true);
        $correo = Validar::correo($b, 'correo', true);
        $clave = Validar::clave($b, 'clave');

        Limite::sumar('registro', $ip, 3600);

        $hash = password_hash($clave, PASSWORD_DEFAULT);

        for ($i = 0; ; $i++) {
            try {
                $usuario = Capsule::connection()->transaction(function () use ($nombreEmpresa, $ruc, $nombre, $correo, $hash, $i) {
                    $empresa = Empresa::create([
                        'C_NOMBRE' => $nombreEmpresa,
                        'C_SLUG' => $this->slugLibre($nombreEmpresa, $i),
                        'C_RUC' => $ruc,
                    ]);

                    return Usuario::create([
                        'ID_EMPRESA' => $empresa->ID,
                        'C_EMAIL' => $correo,
                        'C_CLAVE_HASH' => $hash,
                        'C_NOMBRE' => $nombre,
                        'C_ROL' => 'admin',
                        'D_ULTIMO_ACCESO' => date('Y-m-d H:i:s'),
                    ]);
                });
                break;
            } catch (UniqueConstraintViolationException $e) {
                if (str_contains($e->getMessage(), 'UQ_USUARIOS_EMAIL')) {
                    throw new ApiError('Ya existe una cuenta con ese correo', 409);
                }

                if ($i >= 4) {
                    throw $e;
                }
            }
        }

        $usuario->refresh();
        AuditoriaService::registrar((int) $usuario->ID_EMPRESA, (int) $usuario->ID, 'registro', [], $ip);

        return $this->sesion($usuario);
    }

    public function ingresar(array $b, string $ip): array
    {
        $correo = Validar::correo($b, 'correo', true);
        $clave = $b['clave'] ?? null;

        if (!is_string($clave) || $clave === '' || strlen($clave) > 72) {
            throw new ApiError(self::FALLO_LOGIN);
        }

        Limite::revisar('login_correo', $correo, 5, 900);
        Limite::revisar('login_ip', $ip, 30, 900);

        $usuario = Usuario::where('C_EMAIL', $correo)->where('F_STATUS', 1)->first();
        $correcta = password_verify($clave, $usuario?->C_CLAVE_HASH ?? self::HASH_FALSO);

        if (!$usuario || !$correcta || !$usuario->empresa()->where('F_STATUS', 1)->exists()) {
            Limite::sumar('login_correo', $correo, 900);
            Limite::sumar('login_ip', $ip, 900);

            throw new ApiError(self::FALLO_LOGIN);
        }

        $usuario->update(['D_ULTIMO_ACCESO' => date('Y-m-d H:i:s')]);
        AuditoriaService::registrar((int) $usuario->ID_EMPRESA, (int) $usuario->ID, 'ingreso', [], $ip);

        return $this->sesion($usuario);
    }

    public function sesion(Usuario $usuario): array
    {
        $expira = time() + 60 * 60 * 24;
        $token = JWT::encode([
            'id_usuario' => (int) $usuario->ID,
            'id_empresa' => (int) $usuario->ID_EMPRESA,
            'rol' => $usuario->C_ROL,
            'iat' => time(),
            'exp' => $expira,
            'jti' => bin2hex(random_bytes(8)),
        ], $_ENV['JWT_SECRET'], 'HS256');

        return ['token' => $token, 'expira' => $expira, 'usuario' => $this->formato($usuario)];
    }

    // token nuevo para quien aun tiene sesion, el anterior vence por su cuenta
    public function renovar(int $idUsuario): array
    {
        return $this->sesion(Usuario::findOrFail($idUsuario));
    }

    public function me(int $idUsuario): array
    {
        return $this->formato(Usuario::findOrFail($idUsuario));
    }

    public function salir(string $jwt): void
    {
        Capsule::table('T_TOKEN_BLACKLIST')->insertOrIgnore(['C_TOKEN_HASH' => hash('sha256', $jwt)]);
    }

    public function cambiarClave(int $idUsuario, array $b, string $ip): void
    {
        $usuario = Usuario::findOrFail($idUsuario);
        $actual = $b['actual'] ?? null;
        $nueva = Validar::clave($b, 'nueva', 'la clave nueva');

        Limite::revisar('clave_actual', (string) $idUsuario, 5, 900);

        if (!is_string($actual) || !password_verify($actual, $usuario->C_CLAVE_HASH)) {
            Limite::sumar('clave_actual', (string) $idUsuario, 900);

            throw new ApiError('La clave actual no es correcta');
        }

        $usuario->update(['C_CLAVE_HASH' => password_hash($nueva, PASSWORD_DEFAULT)]);
        AuditoriaService::registrar((int) $usuario->ID_EMPRESA, $idUsuario, 'clave_cambiada', [], $ip);
    }

    private function formato(Usuario $u): array
    {
        return [
            'id' => $u->ID,
            'correo' => $u->C_EMAIL,
            'nombre' => $u->C_NOMBRE,
            'rol' => $u->C_ROL,
            'empresa' => (new EmpresaService())->formato($u->empresa()->firstOrFail()),
        ];
    }

    private function slugLibre(string $nombre, int $intento): string
    {
        $base = $this->slug($nombre);
        $slug = $intento === 0 ? $base : substr($base, 0, 55) . '-' . bin2hex(random_bytes(2));

        return Empresa::where('C_SLUG', $slug)->exists() ? substr($base, 0, 55) . '-' . bin2hex(random_bytes(2)) : $slug;
    }

    private function slug(string $nombre): string
    {
        $texto = strtr(mb_strtolower($nombre), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $texto = trim((string) preg_replace('/[^a-z0-9]+/', '-', $texto), '-');

        return rtrim(substr($texto, 0, 55), '-') ?: 'empresa';
    }
}
