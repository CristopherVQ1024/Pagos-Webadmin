import { ChangeDetectionStrategy, Component, ElementRef, inject, signal } from '@angular/core';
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
  selector: 'app-registro',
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
  templateUrl: './registro.html',
})
export class Registro {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly raiz = inject<ElementRef<HTMLElement>>(ElementRef);

  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly claveVisible = signal(false);

  protected readonly formulario = inject(FormBuilder).nonNullable.group({
    empresa: ['', [Validators.required, Validators.maxLength(150)]],
    ruc: ['', [Validators.pattern(/^\d{11}$/)]],
    nombre: ['', [Validators.required, Validators.maxLength(150)]],
    correo: ['', [Validators.required, Validators.email, Validators.maxLength(190)]],
    clave: ['', [Validators.required, Validators.minLength(10), Validators.maxLength(72)]],
  });

  protected async enviar(): Promise<void> {
    if (this.enviando()) return;
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      this.raiz.nativeElement.querySelector<HTMLElement>('.ng-invalid.mat-mdc-input-element')?.focus();
      return;
    }
    this.enviando.set(true);
    this.error.set(null);
    const { empresa, ruc, nombre, correo, clave } = this.formulario.getRawValue();
    try {
      await this.auth.registrar({
        empresa: empresa.trim(),
        ...(ruc ? { ruc } : {}),
        nombre: nombre.trim(),
        correo: correo.trim(),
        clave,
      });
      await this.router.navigateByUrl('/', { replaceUrl: true });
    } catch (e) {
      this.error.set(mensajeError(e));
      this.enviando.set(false);
    }
  }
}
