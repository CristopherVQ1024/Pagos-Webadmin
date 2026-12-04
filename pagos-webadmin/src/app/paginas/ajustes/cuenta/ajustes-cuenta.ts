import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { AbstractControl, FormControl, FormGroup, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { AuthService } from '../../../core/servicios/auth';
import { mensajeError } from '../../../core/utils/errores';

function coinciden(grupo: AbstractControl): ValidationErrors | null {
  const { nueva, repetir } = grupo.value as { nueva: string; repetir: string };
  return repetir && nueva !== repetir ? { distintas: true } : null;
}

@Component({
  selector: 'app-ajustes-cuenta',
  imports: [ReactiveFormsModule, MatButtonModule, MatFormFieldModule, MatInputModule, Aviso, Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './ajustes-cuenta.html',
  styleUrl: '../_seccion.scss',
})
export class AjustesCuenta {
  protected readonly auth = inject(AuthService);
  protected readonly usuario = this.auth.usuario;

  protected readonly guardando = signal(false);
  protected readonly guardado = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly formulario = new FormGroup(
    {
      actual: new FormControl('', { nonNullable: true, validators: [Validators.required] }),
      nueva: new FormControl('', {
        nonNullable: true,
        validators: [Validators.required, Validators.minLength(10), Validators.maxLength(72)],
      }),
      repetir: new FormControl('', { nonNullable: true, validators: [Validators.required] }),
    },
    { validators: coinciden },
  );

  protected async guardar(): Promise<void> {
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }
    if (this.guardando()) return;
    this.guardando.set(true);
    this.guardado.set(false);
    this.error.set(null);
    const { actual, nueva } = this.formulario.getRawValue();
    try {
      await this.auth.cambiarClave(actual, nueva);
      this.formulario.reset();
      this.guardado.set(true);
    } catch (e) {
      this.error.set(mensajeError(e));
    } finally {
      this.guardando.set(false);
    }
  }
}
