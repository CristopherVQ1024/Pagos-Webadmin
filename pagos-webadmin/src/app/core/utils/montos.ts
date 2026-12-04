import { Moneda } from '../modelos/pago';

const PATRON_MONTO = /^(\d{1,7})(?:[.,](\d{1,2}))?$/;

export function aCentimos(texto: string): number | null {
  const coincidencia = PATRON_MONTO.exec(texto.trim());
  if (!coincidencia) return null;
  const [, enteros, decimales = ''] = coincidencia;
  return Number(enteros) * 100 + Number(decimales.padEnd(2, '0'));
}

export function formatearMonto(centimos: number, moneda: Moneda): string {
  return new Intl.NumberFormat('es-PE', { style: 'currency', currency: moneda }).format(
    centimos / 100,
  );
}
