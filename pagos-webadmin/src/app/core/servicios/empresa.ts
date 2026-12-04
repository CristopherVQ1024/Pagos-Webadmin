import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, firstValueFrom } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Ambiente, Empresa } from '../modelos/empresa';
import { AuthService } from './auth';

export interface CambiosEmpresa {
  nombre?: string;
  ruc?: string;
  correo?: string;
}

// cada cambio actualiza tambien la empresa de la sesion para que el menu lo refleje
@Injectable({ providedIn: 'root' })
export class EmpresaService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly base = `${environment.apiUrl}/empresa`;

  async ver(): Promise<Empresa> {
    return this.guardar(this.http.get<{ empresa: Empresa }>(this.base));
  }

  async actualizar(cambios: CambiosEmpresa): Promise<Empresa> {
    return this.guardar(this.http.put<{ empresa: Empresa }>(this.base, cambios));
  }

  async cambiarAmbiente(ambiente: Ambiente): Promise<Empresa> {
    return this.guardar(this.http.put<{ empresa: Empresa }>(`${this.base}/ambiente`, { ambiente }));
  }

  private async guardar(peticion: Observable<{ empresa: Empresa }>): Promise<Empresa> {
    const { empresa } = await firstValueFrom(peticion);
    this.auth.cambiarEmpresa(empresa);
    return empresa;
  }
}
