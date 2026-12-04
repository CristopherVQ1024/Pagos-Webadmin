import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { RouterLink } from '@angular/router';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { Ambiente } from '../../../core/modelos/empresa';
import { AuthService } from '../../../core/servicios/auth';
import { EmpresaService } from '../../../core/servicios/empresa';
import { mensajeError } from '../../../core/utils/errores';
import { NOMBRE_AMBIENTE } from '../../../core/utils/pasarelas';

@Component({
  selector: 'app-ajustes-empresa',
  imports: [ReactiveFormsModule, RouterLink, MatButtonModule, MatFormFieldModule, MatInputModule, Aviso, Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './ajustes-empresa.html',
  styleUrl: '../_seccion.scss',
})
export class AjustesEmpresa {
  private readonly servicio = inject(EmpresaService);
  private readonly auth = inject(AuthService);

  protected readonly empresa = this.auth.empresa;
  protected readonly esAdmin = this.auth.esAdmin;
  protected readonly nombresAmbiente = NOMBRE_AMBIENTE;

  protected readonly guardando = signal(false);
  protected readonly guardado = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly cambiandoA = signal<Ambiente | null>(null);
  protected readonly errorAmbiente = signal<string | null>(null);
  protected readonly faltaPasarela = signal(false);

  protected readonly formulario = new FormGroup({
    nombre: new FormControl(this.empresa()?.nombre ?? '', {
      nonNullable: true,
      validators: [Validators.required, Validators.maxLength(150)],
    }),
    ruc: new FormControl(this.empresa()?.ruc ?? '', {
      nonNullable: true,
      validators: [Validators.pattern(/^\d{11}$/)],
    }),
    correo: new FormControl(this.empresa()?.correo ?? '', {
      nonNullable: true,
      validators: [Validators.email, Validators.maxLength(190)],
    }),
  });

  protected readonly otroAmbiente = computed<Ambiente>(() =>
    this.empresa()?.ambiente === 'produccion' ? 'pruebas' : 'produccion',
  );

  constructor() {
    if (!this.esAdmin()) this.formulario.disable();
    this.formulario.valueChanges.subscribe(() => this.guardado.set(false));
  }

  protected async guardar(): Promise<void> {
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }
    if (this.guardando()) return;
    this.guardando.set(true);
    this.error.set(null);
    const { nombre, ruc, correo } = this.formulario.getRawValue();
    try {
      const empresa = await this.servicio.actualizar({ nombre: nombre.trim(), ruc: ruc.trim(), correo: correo.trim() });
      this.formulario.reset({ nombre: empresa.nombre, ruc: empresa.ruc ?? '', correo: empresa.correo ?? '' });
      this.guardado.set(true);
    } catch (e) {
      this.error.set(mensajeError(e));
    } finally {
      this.guardando.set(false);
    }
  }

  protected pedirAmbiente(): void {
    this.errorAmbiente.set(null);
    this.faltaPasarela.set(false);
    this.cambiandoA.set(this.otroAmbiente());
  }

  protected async confirmarAmbiente(): Promise<void> {
    const ambiente = this.cambiandoA();
    if (!ambiente || this.guardando()) return;
    this.guardando.set(true);
    try {
      await this.servicio.cambiarAmbiente(ambiente);
      this.cambiandoA.set(null);
    } catch (e) {
      this.errorAmbiente.set(mensajeError(e));
      this.faltaPasarela.set(e instanceof HttpErrorResponse && e.status === 422 && ambiente === 'produccion');
    } finally {
      this.guardando.set(false);
    }
  }
}
