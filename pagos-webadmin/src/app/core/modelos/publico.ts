import { Ambiente } from './empresa';
import { EstadoIntento, EstadoPago, Moneda } from './pago';

export type Flujo = 'token' | 'retorno';

export interface IntentoPublico {
  id: number;
  pasarela: string;
  estado: EstadoIntento;
  mensaje: string | null;
  accion: { tipo: string } | null;
}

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
  pasarelas: { id: string; nombre: string; flujo: Flujo }[];
  intento: IntentoPublico | null;
}

export interface IntentoCreado {
  id: number;
  pasarela: string;
  flujo: Flujo;
  expira_en: string;
}

export interface CheckoutSimulado {
  simulado: true;
  pasarela: string;
  flujo: Flujo;
  monto: number;
  moneda: Moneda;
  url_retorno: string;
}

export interface CheckoutCulqi {
  simulado: false;
  script: string;
  llave_publica: string;
  titulo: string;
  descripcion: string;
  monto: number;
  moneda: Moneda;
  correo: string;
}

export interface CheckoutNiubiz {
  simulado: false;
  script: string;
  session_key: string;
  merchant_id: string;
  purchase_number: string;
  monto: string;
  moneda: Moneda;
  expiracion_minutos: number;
  comercio: string;
  url_retorno: string;
  url_timeout: string;
}

export interface CheckoutPaypal {
  simulado: false;
  script: string;
  client_id: string;
  order_id: string;
  monto: number;
  moneda: Moneda;
}

export type Checkout = CheckoutSimulado | CheckoutCulqi | CheckoutNiubiz | CheckoutPaypal;

export interface RespuestaIntento {
  intento: IntentoCreado;
  checkout: Checkout;
}

export interface RespuestaConfirmar {
  pago: PagoPublico;
  intento: IntentoPublico;
}
