import { Ambiente } from './empresa';
import { EstadoIntento, EstadoPago, Moneda } from './pago';

export interface PagoPublico {
  codigo: string;
  empresa: { nombre: string; slug: string };
  concepto: string;
  monto: number;
  moneda: Moneda;
  estado: EstadoPago;
  vencido: boolean;
  expira_en: string | null;
  ambiente: Ambiente;
  modo: 'simulado' | 'real';
  pasarelas: { id: string; nombre: string; flujo: 'token' | 'retorno' }[];
  intento?: {
    id: number;
    pasarela: string;
    estado: EstadoIntento;
    mensaje: string | null;
    accion: { tipo: string } | null;
  };
}

export interface IntentoCreado {
  id: number;
  pasarela: string;
  flujo: 'token' | 'retorno';
  expira_en: string;
}
