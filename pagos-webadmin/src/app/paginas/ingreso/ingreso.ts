import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { Router, RouterLink } from '@angular/router';

import { Aviso } from '../../compartido/aviso/aviso';
import { Icono } from '../../compartido/icono/icono';
import { AuthService } from '../../core/servicios/auth';
import { mensajeError } from '../../core/utils/errores';
import { Acceso } from '../../layout/acceso/acceso';

@Component({
  selector: 'app-ingreso',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressSpinnerModule,
    Acceso,
    Aviso,
    Icono,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './ingreso.html',
})
export class Ingreso {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly aviso = this.auth.aviso;
  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly claveVisible = signal(false);

  protected readonly formulario = inject(FormBuilder).nonNullable.group({
    correo: ['', [Validators.required, Validators.email]],
    clave: ['', [Validators.required]],
  });

  protected async enviar(): Promise<void> {
    if (this.enviando()) return;
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }
    this.enviando.set(true);
    this.error.set(null);
    const { correo, clave } = this.formulario.getRawValue();
    try {
      await this.auth.ingresar(correo.trim(), clave);
      await this.router.navigateByUrl('/', { replaceUrl: true });
    } catch (e) {
      this.error.set(mensajeError(e));
      this.enviando.set(false);
    }
  }
}
