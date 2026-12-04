import { Empresa } from './empresa';

export type Rol = 'admin' | 'operador';

export interface Usuario {
  id: number;
  correo: string;
  nombre: string;
  rol: Rol;
  empresa: Empresa;
}

export interface UsuarioLista {
  id: number;
  correo: string;
  nombre: string;
  rol: Rol;
  activo: boolean;
  ultimo_acceso: string | null;
}
