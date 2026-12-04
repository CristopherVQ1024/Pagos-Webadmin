import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import { environment } from '../../../environments/environment';
import { PagoPublico, RespuestaConfirmar, RespuestaIntento } from '../modelos/publico';

@Injectable({ providedIn: 'root' })
export class PublicoService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiUrl}/publico/pagos`;

  async ver(codigo: string, intento?: number | null): Promise<PagoPublico> {
    const consulta = intento ? `?intento=${intento}` : '';
    const { pago } = await firstValueFrom(
      this.http.get<{ pago: PagoPublico }>(`${this.base}/${encodeURIComponent(codigo)}${consulta}`),
    );
    return pago;
  }

  crearIntento(codigo: string, pasarela: string, correo: string): Promise<RespuestaIntento> {
    return firstValueFrom(
      this.http.post<RespuestaIntento>(`${this.base}/${encodeURIComponent(codigo)}/intentos`, {
        pasarela,
        correo,
      }),
    );
  }

  confirmar(codigo: string, intento: number, token: string): Promise<RespuestaConfirmar> {
    return firstValueFrom(
      this.http.post<RespuestaConfirmar>(
        `${this.base}/${encodeURIComponent(codigo)}/intentos/${intento}/confirmar`,
        { token },
      ),
    );
  }
}
