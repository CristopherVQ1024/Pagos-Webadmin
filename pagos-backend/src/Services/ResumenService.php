<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Pago;
use App\Support\Validar;
use Illuminate\Database\Capsule\Manager as Capsule;

class ResumenService
{
    private const ESTADOS = ['pendiente', 'pagado', 'fallido', 'anulado'];

    public function ver(int $idEmpresa, array $q): array
    {
        $ambiente = Validar::texto($q, 'ambiente', 'el ambiente', 12) === null
            ? (string) Empresa::where('ID', $idEmpresa)->value('C_AMBIENTE')
            : Validar::opcion($q, 'ambiente', 'el ambiente', ['pruebas', 'produccion']);
        [$desde, $hasta] = PagoService::rango($q);
        $base = fn() => Capsule::table('T_PAGOS')
            ->where('ID_EMPRESA', $idEmpresa)
            ->where('C_AMBIENTE', $ambiente)
            ->when($desde !== null, fn($b) => $b->where('D_CREATE', '>=', "$desde 00:00:00"))
            ->when($hasta !== null, fn($b) => $b->where('D_CREATE', '<=', "$hasta 23:59:59"));
        $sumas = 'COUNT(*) AS cantidad, COALESCE(SUM(IF(C_MONEDA = \'PEN\', N_MONTO, 0)), 0) AS pen, COALESCE(SUM(IF(C_MONEDA = \'USD\', N_MONTO, 0)), 0) AS usd';

        $porEstado = array_fill_keys(self::ESTADOS, ['cantidad' => 0, 'PEN' => 0, 'USD' => 0]);

        foreach ($base()->selectRaw("C_ESTADO, $sumas")->groupBy('C_ESTADO')->get() as $fila) {
            $porEstado[$fila->C_ESTADO] = $this->montos($fila);
        }

        $porPasarela = $base()->where('C_ESTADO', 'pagado')->selectRaw("C_PASARELA, $sumas")->groupBy('C_PASARELA')->orderBy('C_PASARELA')->get()
            ->map(fn($fila) => ['pasarela' => $fila->C_PASARELA] + $this->montos($fila))->all();

        return [
            'cobrado' => ['PEN' => $porEstado['pagado']['PEN'], 'USD' => $porEstado['pagado']['USD']],
            'por_estado' => $porEstado,
            'por_pasarela' => $porPasarela,
            'revisar' => $base()->where('F_REVISAR', 1)->count(),
            'ultimos' => Pago::where('ID_EMPRESA', $idEmpresa)->where('C_AMBIENTE', $ambiente)->orderByDesc('ID')->limit(5)->get()->map(fn(Pago $p) => PagoFormato::lista($p))->all(),
        ];
    }

    private function montos(object $fila): array
    {
        return ['cantidad' => (int) $fila->cantidad, 'PEN' => (int) $fila->pen, 'USD' => (int) $fila->usd];
    }
}
