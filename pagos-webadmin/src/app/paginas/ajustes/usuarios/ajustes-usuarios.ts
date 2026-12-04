import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSelectModule } from '@angular/material/select';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { Rol, UsuarioLista } from '../../../core/modelos/usuario';
import { AuthService } from '../../../core/servicios/auth';
import { UsuariosService } from '../../../core/servicios/usuarios';
import { mensajeError } from '../../../core/utils/errores';
import { formatearFecha } from '../../../core/utils/fechas';
import { iniciales } from '../../../core/utils/iniciales';

const NOMBRE_ROL: Record<Rol, string> = { admin: 'Administrador', operador: 'Operador' };

@Component({
  selector: 'app-ajustes-usuarios',
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressSpinnerModule,
    MatSelectModule,
    Aviso,
    Icono,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './ajustes-usuarios.html',
  styleUrls: ['../_seccion.scss', './ajustes-usuarios.scss'],
})
export class AjustesUsuarios implements OnInit {
  private readonly servicio = inject(UsuariosService);

  protected readonly yo = inject(AuthService).usuario;
  protected readonly nombresRol = NOMBRE_ROL;
  protected readonly roles: Rol[] = ['operador', 'admin'];
  protected readonly iniciales = iniciales;
  protected readonly fecha = formatearFecha;

  protected readonly usuarios = signal<UsuarioLista[] | null>(null);
  protected readonly errorCarga = signal<string | null>(null);
  protected readonly error = signal<string | null>(null);
  protected readonly ocupado = signal<number | 'nuevo' | null>(null);
  protected readonly agregando = signal(false);
  protected readonly desactivando = signal<number | null>(null);
  protected readonly verClave = signal(false);

  protected readonly formulario = new FormGroup({
    nombre: new FormControl('', { nonNullable: true, validators: [Validators.required, Validators.maxLength(150)] }),
    correo: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required, Validators.email, Validators.maxLength(190)],
    }),
    rol: new FormControl<Rol>('operador', { nonNullable: true }),
    clave: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required, Validators.minLength(10), Validators.maxLength(72)],
    }),
  });

  async ngOnInit(): Promise<void> {
    await this.cargar();
  }

  protected async cargar(): Promise<void> {
    this.errorCarga.set(null);
    try {
      this.usuarios.set(await this.servicio.listar());
    } catch (e) {
      this.errorCarga.set(mensajeError(e));
    }
  }

  protected abrir(): void {
    this.formulario.reset();
    this.error.set(null);
    this.agregando.set(true);
  }

  protected async crear(): Promise<void> {
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }
    const { nombre, correo, rol, clave } = this.formulario.getRawValue();
    await this.hacer('nuevo', async () => {
      const usuario = await this.servicio.crear({ nombre: nombre.trim(), correo: correo.trim(), rol, clave });
      this.usuarios.update((lista) => [usuario, ...(lista ?? [])]);
      this.agregando.set(false);
    });
  }

  protected async cambiarRol(u: UsuarioLista, rol: Rol): Promise<void> {
    if (rol === u.rol) return;
    await this.hacer(u.id, async () => {
      const usuario = await this.servicio.cambiarRol(u.id, rol);
      this.reemplazar(usuario);
    });
    // si el cambio fallo el selector vuelve al rol que tenia
    if (this.error()) this.reemplazar({ ...u });
  }

  protected async desactivar(u: UsuarioLista): Promise<void> {
    await this.hacer(u.id, async () => {
      await this.servicio.desactivar(u.id);
      this.reemplazar({ ...u, activo: false });
      this.desactivando.set(null);
    });
  }

  private reemplazar(usuario: UsuarioLista): void {
    this.usuarios.update((lista) => (lista ?? []).map((u) => (u.id === usuario.id ? usuario : u)));
  }

  private async hacer(clave: number | 'nuevo', accion: () => Promise<void>): Promise<void> {
    if (this.ocupado() !== null) return;
    this.ocupado.set(clave);
    this.error.set(null);
    try {
      await accion();
    } catch (e) {
      this.error.set(mensajeError(e));
    } finally {
      this.ocupado.set(null);
    }
  }
}
