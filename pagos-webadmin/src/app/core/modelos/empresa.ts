export type Ambiente = 'pruebas' | 'produccion';

export interface Empresa {
  id: number;
  nombre: string;
  slug: string;
  ruc: string | null;
  correo: string | null;
  ambiente: Ambiente;
}
