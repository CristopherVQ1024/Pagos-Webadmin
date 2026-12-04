<?php

namespace App\Services;

use App\Models\Devolucion;
use App\Models\Pago;
use App\Models\PagoIntento;
use App\Services\Pasarelas\Catalogo;
use Illuminate\Database\Capsule\Manager as Capsule;

class PagoFormato
{
    public static function vencido(Pago $p): bool
    {
        return in_array($p->C_ESTADO, ['pendiente', 'fallido'], true) && $p->D_EXPIRA !== null && $p->D_EXPIRA < date('Y-m-d H:i:s');
    }

    public static function url(Pago $p, string $slug): string
    {
        return rtrim($_ENV['PAGOS_URL_PUBLICA'], '/') . "/pagar/$slug/{$p->C_CODIGO}";
    }

    public static function lista(Pago $p): array
    {
        return [
            'id' => $p->ID,
            'codigo' => $p->C_CODIGO,
            'concepto' => $p->C_CONCEPTO,
            'referencia' => $p->C_REFERENCIA,
            'cliente_nombre' => $p->C_CLIENTE_NOMBRE,
            'monto' => $p->N_MONTO,
            'moneda' => $p->C_MONEDA,
            'estado' => $p->C_ESTADO,
            'pasarela' => $p->C_PASARELA,
            'ambiente' => $p->C_AMBIENTE,
            'revisar' => (int) $p->F_REVISAR === 1,
            'vencido' => self::vencido($p),
            'creado_en' => $p->D_CREATE,
            'pagado_en' => $p->D_PAGADO,
        ];
    }

    public static function detalle(Pago $p, string $slug): array
    {
        $intentos = PagoIntento::where('ID_EMPRESA', $p->ID_EMPRESA)->where('ID_PAGO', $p->ID)->orderBy('ID')->get();
        $devoluciones = Devolucion::where('ID_EMPRESA', $p->ID_EMPRESA)->where('ID_PAGO', $p->ID)->orderBy('ID')->get();
        $usuarios = Capsule::table('T_USUARIOS')->whereIn('ID', $devoluciones->pluck('ID_USUARIO')->all())->pluck('C_NOMBRE', 'ID');

        return self::lista($p) + [
            'url' => self::url($p, $slug),
            'cliente_correo' => $p->C_CLIENTE_CORREO,
            'pasarelas' => $p->C_PASARELAS,
            'revisar_motivo' => $p->C_REVISAR_MOTIVO,
            'expira_en' => $p->D_EXPIRA,
            'anulado_en' => $p->D_ANULADO,
            'intentos' => $intentos->map(fn(PagoIntento $i) => self::intento($i))->all(),
            'devoluciones' => $devoluciones->map(fn(Devolucion $d) => self::devolucion($d, (string) ($usuarios[$d->ID_USUARIO] ?? '')))->all(),
        ];
    }

    public static function intento(PagoIntento $i): array
    {
        $resumen = $i->C_RESUMEN ?? [];

        return [
            'id' => $i->ID,
            'pasarela' => $i->C_PASARELA,
            'estado' => $i->C_ESTADO,
            'monto' => $i->N_MONTO,
            'moneda' => $i->C_MONEDA,
            'referencia' => $i->C_REFERENCIA_PASARELA,
            'autorizacion' => $i->C_AUTORIZACION,
            'mensaje' => $i->C_MENSAJE,
            'detalle' => $i->C_DETALLE,
            'tarjeta' => $resumen['tarjeta'] ?? null,
            'marca' => $resumen['marca'] ?? null,
            'correo_pagador' => $i->C_CORREO_PAGADOR,
            'creado_en' => $i->D_CREATE,
        ];
    }

    public static function devolucion(Devolucion $d, string $usuario): array
    {
        return [
            'id' => $d->ID,
            'tipo' => $d->C_TIPO,
            'monto' => $d->N_MONTO,
            'moneda' => $d->C_MONEDA,
            'motivo' => $d->C_MOTIVO,
            'estado' => $d->C_ESTADO,
            'referencia' => $d->C_REFERENCIA_PASARELA,
            'usuario' => $usuario,
            'creado_en' => $d->D_CREATE,
        ];
    }

    // lo que ve el cliente final, sin correo ni nombre
    public static function publico(Pago $p, string $nombreEmpresa, string $slug, array $disponibles, ?PagoIntento $intento): array
    {
        $datos = [
            'codigo' => $p->C_CODIGO,
            'empresa' => ['nombre' => $nombreEmpresa, 'slug' => $slug],
            'concepto' => $p->C_CONCEPTO,
            'monto' => $p->N_MONTO,
            'moneda' => $p->C_MONEDA,
            'estado' => $p->C_ESTADO,
            'vencido' => self::vencido($p),
            'expira_en' => $p->D_EXPIRA,
            'ambiente' => $p->C_AMBIENTE,
            'modo' => Catalogo::modo(),
            'pasarelas' => array_values(array_map(fn(array $d) => ['id' => $d['pasarela']->id(), 'nombre' => $d['pasarela']->nombre(), 'flujo' => $d['pasarela']->flujo()], $disponibles)),
        ];

        return $datos + ['intento' => $intento === null ? null : self::intentoPublico($intento)];
    }

    public static function intentoPublico(PagoIntento $i): array
    {
        return [
            'id' => $i->ID,
            'pasarela' => $i->C_PASARELA,
            'estado' => $i->C_ESTADO,
            'mensaje' => $i->C_MENSAJE,
            'accion' => $i->C_ESTADO === 'iniciado' ? ($i->C_RESUMEN['accion'] ?? null) : null,
        ];
    }
}
