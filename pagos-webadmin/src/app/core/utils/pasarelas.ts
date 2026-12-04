import { Ambiente } from '../modelos/empresa';
import { Moneda } from '../modelos/pago';
import { ConexionPasarela, EstadoConexion } from '../modelos/pasarela';

export const AMBIENTES: Ambiente[] = ['pruebas', 'produccion'];

export const NOMBRE_AMBIENTE: Record<Ambiente, string> = {
  pruebas: 'Pruebas',
  produccion: 'Producción',
};

export const NOMBRE_MONEDA: Record<Moneda, string> = {
  PEN: 'soles',
  USD: 'dólares',
};

export function estadoConexion(conexion: ConexionPasarela | null | undefined): EstadoConexion {
  if (!conexion) return 'desconectada';
  return conexion.validacion === 'valida' ? 'conectada' : 'invalida';
}

export function esAmbiente(valor: unknown): valor is Ambiente {
  return valor === 'pruebas' || valor === 'produccion';
}
