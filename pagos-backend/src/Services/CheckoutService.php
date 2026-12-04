<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Pago;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Catalogo;
use App\Support\ApiError;
use App\Support\Limite;
use App\Support\Redactar;
use App\Support\Validar;
use Illuminate\Database\Capsule\Manager as Capsule;

class CheckoutService
{
    private const MINUTOS_INTENTO = 30;
    private const MINUTOS_BLOQUEO = 15;

    private ConciliacionService $conciliacion;

    public function __construct()
    {
        $this->conciliacion = new ConciliacionService();
    }

    public function ver(string $codigo, array $q, string $ip): array
    {
        Limite::golpe('publico_ver', $ip, 120, 60);
        $pago = $this->pago($codigo);
        $intento = null;

        if (($idIntento = Validar::id($q, 'intento', 'el intento')) !== null) {
            $intento = PagoIntento::where('ID_PAGO', $pago->ID)->find($idIntento);
            $intento = $intento === null ? null : $this->conciliacion->vencerProcesando($intento);
            $pago->refresh();
        }

        return ['pago' => $this->presentar($pago, $intento)];
    }

    public function crearIntento(string $codigo, array $b, string $ip): array
    {
        Limite::golpe('publico_intento', $ip, 20, 3600);
        $idPasarela = Validar::texto($b, 'pasarela', 'la pasarela', 20, true);
        $correo = Validar::correo($b, 'correo', true);

        [$pago, $intento, $empresa, $disponible] = Capsule::connection()->transaction(fn() => $this->reservar($codigo, $idPasarela, $correo, $ip));
        $cobro = ArmadoCobro::desde($pago, $intento, $empresa, $ip);

        try {
            $checkout = $disponible['pasarela']->prepararCheckout((new CredencialService())->llaves($disponible['credencial']), $cobro);
        } catch (\Throwable $e) {
            $mensaje = $e instanceof ApiError ? $e->getMessage() : 'No se pudo iniciar el pago, intenta de nuevo';

            if (!$e instanceof ApiError) {
                error_log(Redactar::texto(sprintf('Checkout %s %s:%d', substr($e->getMessage(), 0, 300), $e->getFile(), $e->getLine())));
            }

            $intento->update(['C_ESTADO' => 'error', 'C_DETALLE' => mb_substr($mensaje, 0, 255)]);

            throw new ApiError($mensaje, $e instanceof ApiError && $e->status >= 400 ? $e->status : 502);
        }

        return [
            'intento' => ['id' => (int) $intento->ID, 'pasarela' => $idPasarela, 'flujo' => $disponible['pasarela']->flujo(), 'expira_en' => $intento->D_EXPIRA],
            'checkout' => $checkout,
        ];
    }

    public function presentar(Pago $pago, ?PagoIntento $intento): array
    {
        $empresa = $this->empresa($pago);
        $pagable = in_array($pago->C_ESTADO, ['pendiente', 'fallido'], true) && !PagoFormato::vencido($pago);
        $disponibles = $pagable ? DisponibilidadService::pasarelas((int) $pago->ID_EMPRESA, $pago->C_AMBIENTE, $pago->C_MONEDA, (int) $pago->N_MONTO, $pago->C_PASARELAS) : [];

        return PagoFormato::publico($pago, $empresa->C_NOMBRE, $empresa->C_SLUG, $disponibles, $intento);
    }

    public function pago(string $codigo): Pago
    {
        $pago = Pago::where('C_CODIGO', $codigo)->first() ?? throw new ApiError('Cobro no encontrado', 404);
        $this->empresa($pago);

        return $pago;
    }

    public function empresa(Pago $pago): Empresa
    {
        return Empresa::where('F_STATUS', 1)->find($pago->ID_EMPRESA) ?? throw new ApiError('Cobro no encontrado', 404);
    }

    // con el cobro bloqueado revisa las reglas, cancela los intentos abiertos y crea el nuevo
    private function reservar(string $codigo, string $idPasarela, string $correo, string $ip): array
    {
        $pago = Pago::where('C_CODIGO', $codigo)->lockForUpdate()->first() ?? throw new ApiError('Cobro no encontrado', 404);
        $empresa = $this->empresa($pago);

        match (true) {
            $pago->C_ESTADO === 'pagado' => throw new ApiError('Este cobro ya está pagado', 409),
            $pago->C_ESTADO === 'anulado' => throw new ApiError('Este cobro fue anulado', 409),
            PagoFormato::vencido($pago) => throw new ApiError('El enlace de pago venció', 409),
            Catalogo::modo() === 'simulado' && $pago->C_AMBIENTE === 'produccion' => throw new ApiError('El modo simulado solo cobra en pruebas', 409),
            default => null,
        };

        if ((int) $pago->N_INTENTOS >= max((int) ($_ENV['PAGOS_MAX_INTENTOS'] ?? 8), 1)) {
            throw new ApiError('Se alcanzó el máximo de intentos para este cobro', 429);
        }

        $abierto = PagoIntento::where('ID_PAGO', $pago->ID)->whereIn('C_ESTADO', ['procesando', 'desconocido'])->where('D_UPDATE', '>', date('Y-m-d H:i:s', time() - self::MINUTOS_BLOQUEO * 60));

        if ($abierto->exists()) {
            throw new ApiError('Estamos verificando un pago anterior, espera unos minutos antes de intentar de nuevo', 409);
        }

        $disponible = DisponibilidadService::pasarelas((int) $pago->ID_EMPRESA, $pago->C_AMBIENTE, $pago->C_MONEDA, (int) $pago->N_MONTO, $pago->C_PASARELAS)[$idPasarela]
            ?? throw new ApiError('Esa forma de pago no está disponible para este cobro');

        PagoIntento::where('ID_PAGO', $pago->ID)->where('C_ESTADO', 'iniciado')->update(['C_ESTADO' => 'cancelado']);
        $intento = PagoIntento::create([
            'ID_EMPRESA' => $pago->ID_EMPRESA,
            'ID_PAGO' => $pago->ID,
            'ID_CREDENCIAL' => $disponible['credencial']->ID,
            'C_PASARELA' => $idPasarela,
            'N_MONTO' => $pago->N_MONTO,
            'C_MONEDA' => $pago->C_MONEDA,
            'C_CORREO_PAGADOR' => $correo,
            'C_IP' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
            'D_EXPIRA' => date('Y-m-d H:i:s', time() + self::MINUTOS_INTENTO * 60),
        ])->refresh();
        $pago->increment('N_INTENTOS');

        return [$pago, $intento, $empresa, $disponible];
    }
}
