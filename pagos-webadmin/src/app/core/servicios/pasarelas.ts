import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Ambiente } from '../modelos/empresa';
import { ConexionPasarela, ModoPasarelas, PasarelaInfo } from '../modelos/pasarela';
import { AuthService } from './auth';

interface RespuestaLista {
  modo: ModoPasarelas;
  pasarelas: PasarelaInfo[];
}

@Injectable({ providedIn: 'root' })
export class PasarelasService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private empresaCargada: number | null = null;
  private pendiente: Promise<void> | null = null;

  readonly lista = signal<PasarelaInfo[]>([]);
  readonly modo = signal<ModoPasarelas | null>(null);
  readonly cargada = signal(false);
  readonly cargando = signal(false);

  cargar(): Promise<void> {
    return (this.pendiente ??= this.pedir().finally(() => (this.pendiente = null)));
  }

  async conectar(
    pasarela: string,
    ambiente: Ambiente,
    valores: Record<string, string>,
  ): Promise<ConexionPasarela> {
    const { conexion } = await firstValueFrom(
      this.http.put<{ conexion: ConexionPasarela }>(this.ruta(pasarela, ambiente), { valores }),
    );
    this.poner(pasarela, ambiente, conexion);
    return conexion;
  }

  async validar(pasarela: string, ambiente: Ambiente): Promise<ConexionPasarela> {
    const { conexion } = await firstValueFrom(
      this.http.post<{ conexion: ConexionPasarela }>(
        `${this.ruta(pasarela, ambiente)}/validar`,
        {},
      ),
    );
    this.poner(pasarela, ambiente, conexion);
    return conexion;
  }

  async activar(pasarela: string, ambiente: Ambiente, activa: boolean): Promise<ConexionPasarela> {
    const { conexion } = await firstValueFrom(
      this.http.put<{ conexion: ConexionPasarela }>(`${this.ruta(pasarela, ambiente)}/activa`, {
        activa,
      }),
    );
    this.poner(pasarela, ambiente, conexion);
    return conexion;
  }

  async desconectar(pasarela: string, ambiente: Ambiente): Promise<void> {
    await firstValueFrom(this.http.delete(this.ruta(pasarela, ambiente)));
    this.poner(pasarela, ambiente, null);
  }

  private async pedir(): Promise<void> {
    const empresa = this.auth.empresa()?.id ?? null;
    if (empresa !== this.empresaCargada) {
      this.lista.set([]);
      this.modo.set(null);
      this.cargada.set(false);
    }
    this.cargando.set(true);
    try {
      const { modo, pasarelas } = await firstValueFrom(
        this.http.get<RespuestaLista>(`${environment.apiUrl}/pasarelas`),
      );
      this.lista.set(pasarelas);
      this.modo.set(modo);
      this.empresaCargada = empresa;
      this.cargada.set(true);
    } finally {
      this.cargando.set(false);
    }
  }

  private poner(pasarela: string, ambiente: Ambiente, conexion: ConexionPasarela | null): void {
    this.lista.update((lista) =>
      lista.map((p) =>
        p.id === pasarela ? { ...p, conexiones: { ...p.conexiones, [ambiente]: conexion } } : p,
      ),
    );
  }

  private ruta(pasarela: string, ambiente: Ambiente): string {
    return `${environment.apiUrl}/pasarelas/${encodeURIComponent(pasarela)}/${ambiente}`;
  }
}
