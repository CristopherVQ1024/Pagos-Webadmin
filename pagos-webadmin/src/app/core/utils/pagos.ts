import { EstadoIntento, EstadoPago } from '../modelos/pago';

export const NOMBRE_ESTADO_PAGO: Record<EstadoPago, string> = {
  pendiente: 'Pendiente',
  pagado: 'Pagado',
  fallido: 'Fallido',
  anulado: 'Anulado',
};

export const NOMBRE_ESTADO_INTENTO: Record<EstadoIntento, string> = {
  iniciado: 'Iniciado',
  procesando: 'Procesando',
  aprobado: 'Aprobado',
  rechazado: 'Rechazado',
  error: 'Error',
  desconocido: 'Sin confirmar',
  cancelado: 'Cancelado',
  devuelto: 'Devuelto',
};

export const NOMBRE_PASARELA: Record<string, string> = {
  culqi: 'Culqi',
  niubiz: 'Niubiz',
  paypal: 'PayPal',
};

export function nombrePasarela(id: string | null | undefined): string {
  return id ? (NOMBRE_PASARELA[id] ?? id) : '';
}
