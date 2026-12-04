import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Rol, UsuarioLista } from '../modelos/usuario';

export interface NuevoUsuario {
  nombre: string;
  correo: string;
  rol: Rol;
  clave: string;
}

@Injectable({ providedIn: 'root' })
export class UsuariosService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiUrl}/usuarios`;

  async listar(): Promise<UsuarioLista[]> {
    const { usuarios } = await firstValueFrom(
      this.http.get<{ usuarios: UsuarioLista[] }>(this.base, { params: { limit: 200 } }),
    );
    return usuarios;
  }

  async crear(datos: NuevoUsuario): Promise<UsuarioLista> {
    const { usuario } = await firstValueFrom(this.http.post<{ usuario: UsuarioLista }>(this.base, datos));
    return usuario;
  }

  async cambiarRol(id: number, rol: Rol): Promise<UsuarioLista> {
    const { usuario } = await firstValueFrom(
      this.http.put<{ usuario: UsuarioLista }>(`${this.base}/${id}`, { rol }),
    );
    return usuario;
  }

  async desactivar(id: number): Promise<void> {
    await firstValueFrom(this.http.delete(`${this.base}/${id}`));
  }
}
