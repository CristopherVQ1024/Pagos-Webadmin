<?php

namespace App\Services;

use App\Models\Credencial;
use App\Services\Pasarelas\Catalogo;
use App\Services\Pasarelas\Llaves;
use App\Services\Pasarelas\Pasarela;
use App\Support\ApiError;
use App\Support\Cifrado;
use Illuminate\Database\UniqueConstraintViolationException;

class CredencialService
{
    private const AMBIENTES = ['pruebas', 'produccion'];

    public function listar(int $idEmpresa): array
    {
        $filas = Credencial::where('ID_EMPRESA', $idEmpresa)->where('F_STATUS', 1)->get()->groupBy('C_PASARELA');
        $lista = [];

        foreach (Catalogo::todas() as $id => $pasarela) {
            $conexiones = ['pruebas' => null, 'produccion' => null];

            foreach ($filas->get($id, []) as $fila) {
                $conexiones[$fila->C_AMBIENTE] = $this->formato($pasarela, $fila);
            }

            $lista[] = [
                'id' => $id,
                'nombre' => $pasarela->nombre(),
                'flujo' => $pasarela->flujo(),
                'capacidades' => $pasarela->capacidades(),
                'campos' => $pasarela->campos(),
                'guia' => $pasarela->guia(),
                'conexiones' => $conexiones,
            ];
        }

        return $lista;
    }

    public function conectar(int $idEmpresa, int $idUsuario, string $id, string $ambiente, array $b, string $ip): array
    {
        $pasarela = Catalogo::obtener($id);
        $this->ambiente($ambiente);
        $valores = $b['valores'] ?? null;

        if (!is_array($valores)) {
            throw new ApiError('Faltan los valores de la conexión');
        }

        $fila = $this->fila($idEmpresa, $id, $ambiente);
        $conectada = $fila !== null && (int) $fila->F_STATUS === 1 && $fila->C_SECRETO !== null;
        [$publico, $secreto] = $this->separar($pasarela, $valores, $conectada ? ($fila->C_PUBLICO ?? []) : [], $conectada ? $this->secretoGuardado($fila) : []);

        $pasarela->revisarFormato($publico, $secreto, $ambiente);
        $pasarela->validarCredenciales(new Llaves($fila ? (int) $fila->ID : 0, $idEmpresa, $id, $ambiente, $publico, $secreto));

        $fila = $this->guardar($fila, $idEmpresa, $idUsuario, $id, $ambiente, $publico, $secreto);
        AuditoriaService::registrar($idEmpresa, $idUsuario, 'pasarela_conectada', ['pasarela' => $id, 'ambiente' => $ambiente, 'campos' => array_keys($publico + $secreto)], $ip);

        return $this->formato($pasarela, $fila);
    }

    public function revalidar(int $idEmpresa, int $idUsuario, string $id, string $ambiente, string $ip): array
    {
        $pasarela = Catalogo::obtener($id);
        $fila = $this->conectada($idEmpresa, $id, $ambiente);
        $detalle = null;

        try {
            $pasarela->validarCredenciales($this->llaves($fila));
        } catch (ApiError $e) {
            if ($e->status >= 500) {
                throw $e;
            }

            $detalle = mb_substr($e->getMessage(), 0, 255);
        }

        $fila->update(['C_VALIDACION' => $detalle === null ? 'valida' : 'invalida', 'C_VALIDACION_DETALLE' => $detalle, 'D_VALIDADA' => date('Y-m-d H:i:s')]);
        AuditoriaService::registrar($idEmpresa, $idUsuario, 'pasarela_validada', ['pasarela' => $id, 'ambiente' => $ambiente, 'resultado' => $fila->C_VALIDACION], $ip);

        return $this->formato($pasarela, $fila->refresh());
    }

    public function activar(int $idEmpresa, int $idUsuario, string $id, string $ambiente, array $b, string $ip): array
    {
        $pasarela = Catalogo::obtener($id);
        $fila = $this->conectada($idEmpresa, $id, $ambiente);
        $activa = $b['activa'] ?? null;

        if (!is_bool($activa)) {
            throw new ApiError('Indica si la conexión queda activa');
        }

        if ($activa && $fila->C_VALIDACION !== 'valida') {
            throw new ApiError('Valida la conexión antes de activarla');
        }

        $fila->update(['F_ACTIVA' => $activa ? 1 : 0]);
        AuditoriaService::registrar($idEmpresa, $idUsuario, $activa ? 'pasarela_activada' : 'pasarela_desactivada', ['pasarela' => $id, 'ambiente' => $ambiente], $ip);

        return $this->formato($pasarela, $fila->refresh());
    }

    public function desconectar(int $idEmpresa, int $idUsuario, string $id, string $ambiente, string $ip): void
    {
        Catalogo::obtener($id);
        $fila = $this->conectada($idEmpresa, $id, $ambiente);
        $fila->update(['F_STATUS' => 0, 'F_ACTIVA' => 0, 'C_SECRETO' => null, 'C_PISTAS' => []]);
        AuditoriaService::registrar($idEmpresa, $idUsuario, 'pasarela_desconectada', ['pasarela' => $id, 'ambiente' => $ambiente], $ip);
    }

    public function llaves(Credencial $c): Llaves
    {
        $secreto = Cifrado::descifrar((string) $c->C_SECRETO, Cifrado::contexto((int) $c->ID_EMPRESA, $c->C_PASARELA, $c->C_AMBIENTE));

        return new Llaves((int) $c->ID, (int) $c->ID_EMPRESA, $c->C_PASARELA, $c->C_AMBIENTE, $c->C_PUBLICO ?? [], $secreto);
    }

    public function disponible(int $idEmpresa, string $pasarela, string $ambiente): ?Credencial
    {
        return Credencial::where('ID_EMPRESA', $idEmpresa)
            ->where('C_PASARELA', $pasarela)
            ->where('C_AMBIENTE', $ambiente)
            ->where('F_STATUS', 1)
            ->where('F_ACTIVA', 1)
            ->where('C_VALIDACION', 'valida')
            ->whereNotNull('C_SECRETO')
            ->first();
    }

    private function separar(Pasarela $pasarela, array $valores, array $publicoGuardado, array $secretoGuardado): array
    {
        $publico = [];
        $secreto = [];

        foreach ($pasarela->campos() as $campo) {
            $clave = $campo['clave'];
            $valor = $this->valor($valores, $clave);

            if ($campo['secreto']) {
                $secreto[$clave] = $valor ?? ($secretoGuardado[$clave] ?? '');
            } else {
                $publico[$clave] = array_key_exists($clave, $valores) ? ($valor ?? '') : ($publicoGuardado[$clave] ?? '');
            }
        }

        return [array_filter($publico, fn($v) => $v !== ''), array_filter($secreto, fn($v) => $v !== '')];
    }

    private function valor(array $valores, string $clave): ?string
    {
        $valor = $valores[$clave] ?? null;

        if ($valor === null) {
            return null;
        }

        if (is_int($valor)) {
            $valor = (string) $valor;
        }

        if (!is_string($valor) || mb_strlen(trim($valor)) > 500) {
            throw new ApiError('El valor enviado para ' . $clave . ' no es válido');
        }

        return trim($valor) === '' ? null : trim($valor);
    }

    // si no se puede descifrar con la llave actual se piden los secretos de nuevo
    private function secretoGuardado(Credencial $fila): array
    {
        try {
            return Cifrado::descifrar((string) $fila->C_SECRETO, Cifrado::contexto((int) $fila->ID_EMPRESA, $fila->C_PASARELA, $fila->C_AMBIENTE));
        } catch (\Throwable) {
            return [];
        }
    }

    private function guardar(?Credencial $fila, int $idEmpresa, int $idUsuario, string $id, string $ambiente, array $publico, array $secreto): Credencial
    {
        $datos = [
            'ID_USUARIO' => $idUsuario,
            'C_PUBLICO' => $publico,
            'C_SECRETO' => Cifrado::cifrar($secreto, Cifrado::contexto($idEmpresa, $id, $ambiente)),
            'C_PISTAS' => array_map(fn($v) => $this->pista((string) $v), $secreto),
            'C_VALIDACION' => 'valida',
            'C_VALIDACION_DETALLE' => null,
            'D_VALIDADA' => date('Y-m-d H:i:s'),
        ];

        if ($fila !== null) {
            $fila->update($datos + ['F_STATUS' => 1, 'F_ACTIVA' => (int) $fila->F_STATUS === 1 ? $fila->F_ACTIVA : 1]);

            return $fila->refresh();
        }

        try {
            return Credencial::create($datos + ['ID_EMPRESA' => $idEmpresa, 'C_PASARELA' => $id, 'C_AMBIENTE' => $ambiente, 'C_WEBHOOK_CLAVE' => bin2hex(random_bytes(16)), 'F_ACTIVA' => 1])->refresh();
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('Se está guardando esta conexión desde otra solicitud, intenta de nuevo', 409);
        }
    }

    // solo las llaves con prefijo conocido muestran el inicio, el resto solo el final
    private function pista(string $valor): string
    {
        return preg_match('/^sk_(test|live)_/', $valor) ? Cifrado::pista($valor) : '••••' . mb_substr($valor, -2);
    }

    private function formato(Pasarela $pasarela, Credencial $c): array
    {
        $webhook = $pasarela->capacidades()['webhook'] ? rtrim($_ENV['API_URL_PUBLICA'], '/') . "/webhooks/{$c->C_PASARELA}/{$c->C_WEBHOOK_CLAVE}" : null;

        return [
            'activa' => (int) $c->F_ACTIVA === 1,
            'validacion' => $c->C_VALIDACION,
            'validacion_detalle' => $c->C_VALIDACION_DETALLE,
            'validada_en' => $c->D_VALIDADA,
            'publico' => $c->C_PUBLICO ?: new \stdClass(),
            'pistas' => $c->C_PISTAS ?: new \stdClass(),
            'webhook_url' => $webhook,
            'monedas' => $pasarela->monedas($c->C_PUBLICO ?? []),
            'actualizada_en' => $c->D_UPDATE,
        ];
    }

    private function fila(int $idEmpresa, string $pasarela, string $ambiente): ?Credencial
    {
        return Credencial::where('ID_EMPRESA', $idEmpresa)->where('C_PASARELA', $pasarela)->where('C_AMBIENTE', $ambiente)->first();
    }

    private function conectada(int $idEmpresa, string $pasarela, string $ambiente): Credencial
    {
        $this->ambiente($ambiente);
        $fila = $this->fila($idEmpresa, $pasarela, $ambiente);

        if ($fila === null || (int) $fila->F_STATUS !== 1 || $fila->C_SECRETO === null) {
            throw new ApiError('Conexión no encontrada', 404);
        }

        return $fila;
    }

    private function ambiente(string $ambiente): void
    {
        if (!in_array($ambiente, self::AMBIENTES, true)) {
            throw new ApiError('Ambiente no válido');
        }
    }
}
