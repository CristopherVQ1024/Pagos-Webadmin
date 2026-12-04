import { HttpClient, HttpErrorResponse, HttpRequest } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { firstValueFrom, timeout } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Empresa } from '../modelos/empresa';
import { DatosRegistro, Sesion } from '../modelos/sesion';
import { Usuario } from '../modelos/usuario';

export interface AvisoSesion {
  mensaje: string;
  detalle?: string;
}

const CLAVE_SESION = 'pagos.sesion';
const CLAVE_AVISO = 'pagos.aviso';
const RENOVAR_ANTES = 12 * 3600;
const AVISOS_SESION: Record<string, string> = {
  sesion_vencida: 'Tu sesión venció, ingresa de nuevo.',
  sesion_cerrada: 'Tu sesión se cerró, ingresa de nuevo.',
  usuario_no_disponible: 'Tu usuario ya no tiene acceso al panel. Consulta con el administrador de tu empresa.',
};
const AVISO_SESION = 'Tu sesión ya no es válida, ingresa de nuevo.';

function leerAviso(): AvisoSesion | null {
  try {
    return JSON.parse(sessionStorage.getItem(CLAVE_AVISO) ?? 'null') as AvisoSesion | null;
  } catch {
    return null;
  }
}

function vencida(sesion: Sesion): boolean {
  return sesion.expira !== undefined && sesion.expira * 1000 <= Date.now();
}

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);
  private iniciando = false;
  private renovando: Promise<void> | null = null;
  private ultimoFallo = 0;

  readonly aviso = signal<AvisoSesion | null>(leerAviso());
  private readonly guardada = signal<Sesion | null>(this.leer());

  readonly token = computed(() => this.guardada()?.token ?? null);
  readonly autenticado = computed(() => this.guardada() !== null);
  readonly usuario = computed(() => this.guardada()?.usuario ?? null);
  readonly empresa = computed(() => this.guardada()?.usuario.empresa ?? null);
  readonly esAdmin = computed(() => this.guardada()?.usuario.rol === 'admin');

  async ingresar(correo: string, clave: string): Promise<void> {
    const sesion = await firstValueFrom(this.http.post<Sesion>(`${environment.apiUrl}/auth/login`, { correo, clave }));
    this.guardar(sesion);
  }

  async registrar(datos: DatosRegistro): Promise<void> {
    const sesion = await firstValueFrom(this.http.post<Sesion>(`${environment.apiUrl}/auth/registro`, datos));
    this.guardar(sesion);
  }

  async iniciar(): Promise<void> {
    if (!this.token()) return;
    this.iniciando = true;
    try {
      if (this.debeRenovar()) await this.renovar();
      else await this.refrescar();
    } finally {
      this.iniciando = false;
    }
  }

  async refrescar(): Promise<void> {
    const token = this.token();
    const actual = this.guardada();
    if (!token || !actual) return;
    try {
      const { usuario } = await firstValueFrom(
        this.http.get<{ usuario: Usuario }>(`${environment.apiUrl}/auth/me`).pipe(timeout(5000)),
      );
      if (this.token() === token) this.guardar({ ...actual, usuario });
    } catch {
      // sin conexión se usa lo guardado y una sesión rechazada la cierra el interceptor
    }
  }

  vigente(): boolean {
    const sesion = this.guardada();
    if (!sesion) return false;
    if (vencida(sesion)) {
      this.descartar();
      this.ponerAviso({ mensaje: AVISOS_SESION['sesion_vencida'] });
      return false;
    }
    if (this.debeRenovar() && !this.renovando && Date.now() - this.ultimoFallo > 60_000) void this.renovar();
    return true;
  }

  sesionRechazada(token: string, peticion: HttpRequest<unknown>, error: HttpErrorResponse): void {
    const otra = this.leerGuardada();
    if (otra && otra.token !== token && !vencida(otra)) {
      this.guardada.set(otra);
      return;
    }
    this.descartar();
    const aviso: AvisoSesion = { mensaje: AVISOS_SESION[error.error?.codigo] ?? AVISO_SESION };
    if (peticion.method !== 'GET' && !peticion.url.includes('/auth/')) {
      aviso.detalle = 'Tu último cambio no se guardó, revísalo al volver.';
    }
    this.ponerAviso(aviso);
    if (!this.iniciando) this.router.navigateByUrl('/ingreso').catch(() => location.assign('/ingreso'));
  }

  async cambiarClave(actual: string, nueva: string): Promise<void> {
    await firstValueFrom(this.http.put(`${environment.apiUrl}/auth/clave`, { actual, nueva }));
  }

  cerrarAviso(): void {
    this.aviso.set(null);
    sessionStorage.removeItem(CLAVE_AVISO);
  }

  cambiarEmpresa(empresa: Empresa): void {
    const actual = this.guardada();
    if (actual) this.guardar({ ...actual, usuario: { ...actual.usuario, empresa } });
  }

  salir(): void {
    const token = this.token();
    if (token) {
      this.http
        .post(`${environment.apiUrl}/auth/logout`, {}, { headers: { Authorization: `Bearer ${token}` } })
        .subscribe({ error: () => undefined });
    }
    this.descartar();
    this.router.navigateByUrl('/ingreso').catch(() => location.assign('/ingreso'));
  }

  descartar(): void {
    localStorage.removeItem(CLAVE_SESION);
    this.guardada.set(null);
  }

  private renovar(): Promise<void> {
    return (this.renovando ??= this.pedirRenovacion().finally(() => (this.renovando = null)));
  }

  private async pedirRenovacion(): Promise<void> {
    const token = this.token();
    if (!token) return;
    try {
      const sesion = await firstValueFrom(
        this.http.post<Sesion>(`${environment.apiUrl}/auth/renovar`, {}).pipe(timeout(5000)),
      );
      if (this.token() === token) this.guardar(sesion);
    } catch {
      this.ultimoFallo = Date.now();
    }
  }

  private debeRenovar(): boolean {
    const expira = this.guardada()?.expira;
    return expira === undefined || expira * 1000 - Date.now() < RENOVAR_ANTES * 1000;
  }

  private ponerAviso(aviso: AvisoSesion): void {
    this.aviso.set(aviso);
    sessionStorage.setItem(CLAVE_AVISO, JSON.stringify(aviso));
  }

  private guardar({ token, expira, usuario }: Sesion): void {
    const sesion = { token, expira, usuario };
    localStorage.setItem(CLAVE_SESION, JSON.stringify(sesion));
    this.guardada.set(sesion);
    this.cerrarAviso();
  }

  private leer(): Sesion | null {
    const sesion = this.leerGuardada();
    if (sesion && vencida(sesion)) {
      localStorage.removeItem(CLAVE_SESION);
      this.ponerAviso({ mensaje: AVISOS_SESION['sesion_vencida'] });
      return null;
    }
    return sesion;
  }

  private leerGuardada(): Sesion | null {
    try {
      const sesion = JSON.parse(localStorage.getItem(CLAVE_SESION) ?? 'null') as Sesion | null;
      return sesion?.token && sesion.usuario ? sesion : null;
    } catch {
      return null;
    }
  }
}
