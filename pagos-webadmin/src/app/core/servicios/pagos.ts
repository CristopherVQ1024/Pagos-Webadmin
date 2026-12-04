import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import { environment } from '../../../environments/environment';
import { FiltrosPagos, NuevoPago, PagoDetalle, PagoLista } from '../modelos/pago';

@Injectable({ providedIn: 'root' })
export class PagosService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiUrl}/pagos`;

  async listar(filtros: FiltrosPagos): Promise<PagoLista[]> {
    let params = new HttpParams();
    for (const [clave, valor] of Object.entries(filtros)) {
      if (valor !== undefined && valor !== '') params = params.set(clave, String(valor));
    }
    const { pagos } = await firstValueFrom(this.http.get<{ pagos: PagoLista[] }>(this.base, { params }));
    return pagos;
  }

  async crear(datos: NuevoPago): Promise<PagoDetalle> {
    const { pago } = await firstValueFrom(this.http.post<{ pago: PagoDetalle }>(this.base, datos));
    return pago;
  }

  async ver(id: number): Promise<PagoDetalle> {
    const { pago } = await firstValueFrom(this.http.get<{ pago: PagoDetalle }>(`${this.base}/${id}`));
    return pago;
  }

  async anular(id: number): Promise<PagoDetalle> {
    const { pago } = await firstValueFrom(
      this.http.post<{ pago: PagoDetalle }>(`${this.base}/${id}/anular`, {}),
    );
    return pago;
  }

  async marcarRevisado(id: number): Promise<PagoDetalle> {
    const { pago } = await firstValueFrom(
      this.http.post<{ pago: PagoDetalle }>(`${this.base}/${id}/revisado`, {}),
    );
    return pago;
  }
}
