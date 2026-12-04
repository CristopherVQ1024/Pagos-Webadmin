import { Ambiente } from './empresa';

export type Moneda = 'PEN' | 'USD';
export type EstadoPago = 'pendiente' | 'pagado' | 'fallido' | 'anulado';
export type EstadoIntento =
  | 'iniciado'
  | 'procesando'
  | 'aprobado'
  | 'rechazado'
  | 'error'
  | 'desconocido'
  | 'cancelado'
  | 'devuelto';

export interface FiltrosPagos {
  estado?: EstadoPago;
  buscar?: string;
  antes_de?: number;
  limit?: number;
}

export interface PagoLista {
  id: number;
  codigo: string;
  concepto: string;
  referencia: string | null;
  cliente_nombre: string | null;
  monto: number;
  moneda: Moneda;
  estado: EstadoPago;
  pasarela: string | null;
  ambiente: Ambiente;
  revisar: boolean;
  vencido: boolean;
  creado_en: string;
  pagado_en: string | null;
}

export interface IntentoPago {
  id: number;
  pasarela: string;
  estado: EstadoIntento;
  monto: number;
  moneda: Moneda;
  referencia: string | null;
  autorizacion: string | null;
  mensaje: string | null;
  detalle: string | null;
  tarjeta: string | null;
  marca: string | null;
  correo_pagador: string | null;
  creado_en: string;
}

export interface Devolucion {
  id: number;
  tipo: 'api' | 'externa';
  monto: number;
  moneda: Moneda;
  motivo: string;
  estado: string;
  referencia: string | null;
  usuario: string | null;
  creado_en: string;
}

export interface PagoDetalle extends PagoLista {
  url: string;
  cliente_correo: string | null;
  pasarelas: string[] | null;
  revisar_motivo: string | null;
  expira_en: string | null;
  anulado_en: string | null;
  intentos: IntentoPago[];
  devoluciones: Devolucion[];
}

export interface NuevoPago {
  monto: number;
  moneda: Moneda;
  concepto: string;
  referencia?: string;
  cliente_nombre?: string;
  cliente_correo?: string;
  pasarelas?: string[];
  expira_horas?: 24 | 72 | 168 | null;
}
