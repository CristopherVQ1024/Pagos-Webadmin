import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import { environment } from '../../../environments/environment';
import { FiltrosResumen, Resumen } from '../modelos/resumen';

@Injectable({ providedIn: 'root' })
export class ResumenService {
  private readonly http = inject(HttpClient);

  async ver(filtros: FiltrosResumen = {}): Promise<Resumen> {
    let params = new HttpParams();
    for (const [clave, valor] of Object.entries(filtros)) {
      if (valor) params = params.set(clave, valor);
    }
    const { resumen } = await firstValueFrom(
      this.http.get<{ resumen: Resumen }>(`${environment.apiUrl}/resumen`, { params }),
    );
    return resumen;
  }
}
