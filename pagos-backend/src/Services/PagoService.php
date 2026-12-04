<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Pago;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Catalogo;
use App\Support\ApiError;
use App\Support\Validar;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\UniqueConstraintViolationException;

class PagoService
{
    private const ESTADOS = ['pendiente', 'pagado', 'fallido', 'anulado'];
    private const HORAS = [24, 72, 168];

    public function listar(int $idEmpresa, array $q): array
    {
        [$limite, $antes] = Validar::pagina($q);
        $consulta = Pago::where('ID_EMPRESA', $idEmpresa)->when($antes > 0, fn($b) => $b->where('ID', '<', $antes));

        if (($estado = Validar::texto($q, 'estado', 'el estado', 20)) !== null) {
            $consulta->where('C_ESTADO', Validar::opcion($q, 'estado', 'el estado', self::ESTADOS));
        }

        if (($pasarela = Validar::texto($q, 'pasarela', 'la pasarela', 20)) !== null) {
            $consulta->where('C_PASARELA', $pasarela);
        }

        if (($ambiente = Validar::texto($q, 'ambiente', 'el ambiente', 12)) !== null) {
            $consulta->where('C_AMBIENTE', Validar::opcion($q, 'ambiente', 'el ambiente', ['pruebas', 'produccion']));
        }

        if (($buscar = Validar::texto($q, 'buscar', 'la búsqueda', 100)) !== null) {
            $like = Validar::like($buscar);
            $consulta->where(fn($b) => $b->where('C_CONCEPTO', 'like', $like)->orWhere('C_REFERENCIA', 'like', $like)->orWhere('C_CLIENTE_CORREO', 'like', $like)->orWhere('C_CLIENTE_NOMBRE', 'like', $like)->orWhere('C_CODIGO', 'like', $like));
        }

        [$desde, $hasta] = self::rango($q);
        $consulta->when($desde !== null, fn($b) => $b->where('D_CREATE', '>=', "$desde 00:00:00"))->when($hasta !== null, fn($b) => $b->where('D_CREATE', '<=', "$hasta 23:59:59"));

        return $consulta->orderByDesc('ID')->limit($limite)->get()->map(fn(Pago $p) => PagoFormato::lista($p))->all();
    }

    public function crear(int $idEmpresa, int $idUsuario, array $b, string $ip): array
    {
        $monto = Validar::centimos($b, 'monto', 100, 10000000);
        $moneda = Validar::moneda($b, 'moneda');
        $concepto = Validar::texto($b, 'concepto', 'el concepto', 150, true);
        $referencia = Validar::texto($b, 'referencia', 'la referencia', 60);
        $nombre = Validar::texto($b, 'cliente_nombre', 'el nombre del cliente', 150);
        $correo = Validar::correo($b, 'cliente_correo');
        $permitidas = $this->permitidas($b);
        $horas = $this->horas($b);
        $empresa = Empresa::where('F_STATUS', 1)->find($idEmpresa) ?? throw new ApiError('Empresa no encontrada', 404);

        $this->haySalida($idEmpresa, $empresa->C_AMBIENTE, $moneda, $monto, $permitidas);

        try {
            $pago = Pago::create([
                'ID_EMPRESA' => $idEmpresa,
                'ID_USUARIO' => $idUsuario,
                'C_CODIGO' => bin2hex(random_bytes(12)),
                'C_AMBIENTE' => $empresa->C_AMBIENTE,
                'N_MONTO' => $monto,
                'C_MONEDA' => $moneda,
                'C_CONCEPTO' => $concepto,
                'C_REFERENCIA' => $referencia,
                'C_CLIENTE_NOMBRE' => $nombre,
                'C_CLIENTE_CORREO' => $correo,
                'C_PASARELAS' => $permitidas,
                'D_EXPIRA' => $horas === null ? null : date('Y-m-d H:i:s', time() + $horas * 3600),
            ])->refresh();
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('Ya existe un cobro con esa referencia', 409);
        }

        AuditoriaService::registrar($idEmpresa, $idUsuario, 'pago_creado', ['pago' => $pago->ID, 'monto' => $monto, 'moneda' => $moneda], $ip);

        return PagoFormato::detalle($pago, $empresa->C_SLUG);
    }

    public function ver(int $idEmpresa, int $id): array
    {
        return $this->detalle($this->propio($idEmpresa, $id));
    }

    public function anular(int $idEmpresa, int $idUsuario, int $id, string $ip): array
    {
        $pago = Capsule::connection()->transaction(function () use ($idEmpresa, $id) {
            $pago = Pago::where('ID_EMPRESA', $idEmpresa)->lockForUpdate()->find($id) ?? throw new ApiError('Cobro no encontrado', 404);

            if (!in_array($pago->C_ESTADO, ['pendiente', 'fallido'], true)) {
                throw new ApiError('Solo se puede anular un cobro pendiente o fallido', 409);
            }

            $enCurso = PagoIntento::where('ID_PAGO', $id)->where('C_ESTADO', 'procesando')->where('D_UPDATE', '>', date('Y-m-d H:i:s', time() - ConciliacionService::ESPERA_PROCESANDO));

            if ($enCurso->exists()) {
                throw new ApiError('Hay un pago en proceso, espera un momento e inténtalo de nuevo', 409);
            }

            PagoIntento::where('ID_PAGO', $id)->where('C_ESTADO', 'iniciado')->update(['C_ESTADO' => 'cancelado']);
            $pago->update(['C_ESTADO' => 'anulado', 'D_ANULADO' => date('Y-m-d H:i:s')]);

            return $pago;
        });

        AuditoriaService::registrar($idEmpresa, $idUsuario, 'pago_anulado', ['pago' => $id], $ip);

        return $this->detalle($pago->refresh());
    }

    public function marcarRevisado(int $idEmpresa, int $idUsuario, int $id, string $ip): array
    {
        $pago = $this->propio($idEmpresa, $id);

        if ((int) $pago->F_REVISAR === 1) {
            $pago->update(['F_REVISAR' => 0, 'C_REVISAR_MOTIVO' => null]);
            AuditoriaService::registrar($idEmpresa, $idUsuario, 'pago_revisado', ['pago' => $id], $ip);
        }

        return $this->detalle($pago->refresh());
    }

    // fechas AAAA-MM-DD de los filtros, ambas opcionales
    public static function rango(array $q): array
    {
        $fechas = [];

        foreach (['desde', 'hasta'] as $clave) {
            $valor = Validar::texto($q, $clave, "la fecha $clave", 10);
            $fecha = $valor === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $valor);

            if ($valor !== null && ($fecha === false || $fecha->format('Y-m-d') !== $valor)) {
                throw new ApiError("La fecha $clave debe tener el formato AAAA-MM-DD");
            }

            $fechas[] = $valor;
        }

        return $fechas;
    }

    private function propio(int $idEmpresa, int $id): Pago
    {
        return Pago::where('ID_EMPRESA', $idEmpresa)->find($id) ?? throw new ApiError('Cobro no encontrado', 404);
    }

    private function detalle(Pago $pago): array
    {
        return PagoFormato::detalle($pago, (string) Empresa::where('ID', $pago->ID_EMPRESA)->value('C_SLUG'));
    }

    private function permitidas(array $b): ?array
    {
        if (!isset($b['pasarelas'])) {
            return null;
        }

        $lista = array_values(array_unique(Validar::listaTextos($b, 'pasarelas', 'las pasarelas', 10, 20)));

        foreach ($lista as $id) {
            if (!array_key_exists($id, Catalogo::todas())) {
                throw new ApiError("La pasarela $id no existe");
            }
        }

        return $lista ?: null;
    }

    private function horas(array $b): ?int
    {
        $horas = $b['expira_horas'] ?? null;

        if ($horas !== null && (!is_int($horas) || !in_array($horas, self::HORAS, true))) {
            throw new ApiError('La vigencia debe ser 24, 72 o 168 horas, o null para que no venza');
        }

        return $horas;
    }

    private function haySalida(int $idEmpresa, string $ambiente, string $moneda, int $monto, ?array $permitidas): void
    {
        if (DisponibilidadService::pasarelas($idEmpresa, $ambiente, $moneda, $monto, $permitidas)) {
            return;
        }

        $minimo = DisponibilidadService::minimo($idEmpresa, $ambiente, $moneda, $permitidas);

        if ($minimo === null) {
            throw new ApiError("No hay una pasarela conectada y activa para cobrar en $moneda en el ambiente de $ambiente");
        }

        throw new ApiError('El monto mínimo para cobrar es ' . ($moneda === 'PEN' ? 'S/ ' : 'US$ ') . number_format($minimo / 100, 2, '.', ''));
    }
}
