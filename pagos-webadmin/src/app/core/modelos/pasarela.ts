import { Ambiente } from './empresa';
import { Moneda } from './pago';

export type Validacion = 'valida' | 'invalida';
export type EstadoValidacion = 'inactiva' | 'validando' | 'valida' | 'rechazada' | 'caida';
export type ModoPasarelas = 'simulado' | 'real';
export type EstadoConexion = 'conectada' | 'invalida' | 'desconectada';

export interface CampoPasarela {
  clave: string;
  etiqueta: string;
  secreto: boolean;
  obligatorio: boolean;
  patron: string | null;
  ayuda: string | null;
  ejemplo: string | null;
}

export interface ConexionPasarela {
  activa: boolean;
  validacion: Validacion;
  validacion_detalle: string | null;
  validada_en: string | null;
  publico: Record<string, string>;
  pistas: Record<string, string>;
  webhook_url: string | null;
  monedas: Moneda[];
  actualizada_en: string | null;
}

export interface PasarelaInfo {
  id: string;
  nombre: string;
  flujo: 'token' | 'retorno';
  capacidades: {
    devolucion: boolean;
    webhook: boolean;
    minimos: Record<Moneda, number>;
  };
  campos: CampoPasarela[];
  guia: {
    enlace: string;
    pasos: string[];
    webhook?: { pasos: string[]; eventos: string[] };
  };
  conexiones: Record<Ambiente, ConexionPasarela | null>;
}
