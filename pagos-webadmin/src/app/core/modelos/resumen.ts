import { EstadoPago, Moneda, PagoLista } from './pago';

export type Montos = { cantidad: number } & Record<Moneda, number>;

export interface Resumen {
  cobrado: Record<Moneda, number>;
  por_estado: Record<EstadoPago, Montos>;
  por_pasarela: ({ pasarela: string } & Montos)[];
  revisar: number;
  ultimos: PagoLista[];
}

export interface FiltrosResumen {
  desde?: string;
  hasta?: string;
}
