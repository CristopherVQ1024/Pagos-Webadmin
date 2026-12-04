import { Usuario } from './usuario';

export interface Sesion {
  token: string;
  expira: number;
  usuario: Usuario;
}

export interface DatosRegistro {
  empresa: string;
  ruc?: string;
  nombre: string;
  correo: string;
  clave: string;
}
