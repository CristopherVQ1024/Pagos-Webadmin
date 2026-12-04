import { ChangeDetectionStrategy, Component, ElementRef, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import {
  AbstractControl,
  FormBuilder,
  ReactiveFormsModule,
  ValidationErrors,
  Validators,
} from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSelectModule } from '@angular/material/select';
import { Router, RouterLink } from '@angular/router';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { Moneda, NuevoPago } from '../../../core/modelos/pago';
import { AuthService } from '../../../core/servicios/auth';
import { PagosService } from '../../../core/servicios/pagos';
import { PasarelasService } from '../../../core/servicios/pasarelas';
import { mensajeError } from '../../../core/utils/errores';
import { aCentimos, formatearMonto } from '../../../core/utils/montos';

type Vigencia = 'sin' | '24' | '72' | '168';

function montoValido(control: AbstractControl<string>): ValidationErrors | null {
  if (!control.value) return null;
  const centimos = aCentimos(control.value);
  if (centimos === null) return { formato: true };
  return centimos < 100 ? { minimo: true } : null;
}

@Component({
  selector: 'app-pago-nuevo',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    MatButtonModule,
    MatButtonToggleModule,
    MatCheckboxModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressSpinnerModule,
    MatSelectModule,
    Aviso,
    Icono,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './pago-nuevo.html',
  styleUrl: './pago-nuevo.scss',
})
export class PagoNuevo {
  private readonly pagos = inject(PagosService);
  private readonly pasarelasServicio = inject(PasarelasService);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly raiz = inject<ElementRef<HTMLElement>>(ElementRef);

  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly elegidas = signal<string[]>([]);

  protected readonly formulario = inject(FormBuilder).nonNullable.group({
    concepto: ['', [Validators.required, Validators.maxLength(150)]],
    monto: ['', [Validators.required, montoValido]],
    moneda: ['PEN' as Moneda],
    referencia: ['', [Validators.maxLength(60)]],
    clienteNombre: ['', [Validators.maxLength(150)]],
    clienteCorreo: ['', [Validators.email, Validators.maxLength(190)]],
    vigencia: ['sin' as Vigencia],
  });

  private readonly moneda = toSignal(this.formulario.controls.moneda.valueChanges, {
    initialValue: this.formulario.controls.moneda.value,
  });
  private readonly montoTexto = toSignal(this.formulario.controls.monto.valueChanges, {
    initialValue: '',
  });

  protected readonly ambiente = computed(() => this.auth.empresa()?.ambiente ?? 'pruebas');

  // pasarelas conectadas, validas y activas en el ambiente de la empresa que cobran esta moneda
  protected readonly disponibles = computed(() => {
    const ambiente = this.ambiente();
    const moneda = this.moneda();
    return this.pasarelasServicio
      .lista()
      .filter((p) => {
        const c = p.conexiones[ambiente];
        return c && c.activa && c.validacion === 'valida' && c.monedas.includes(moneda);
      })
      .map((p) => {
        const minimo = p.capacidades.minimos[moneda];
        return { id: p.id, nombre: p.nombre, minimo: minimo ? formatearMonto(minimo, moneda) : '' };
      });
  });

  protected readonly vistaMonto = computed(() => {
    const centimos = aCentimos(this.montoTexto() ?? '');
    return centimos === null ? '' : formatearMonto(centimos, this.moneda());
  });

  constructor() {
    if (!this.pasarelasServicio.cargada()) void this.pasarelasServicio.cargar().catch(() => undefined);
  }

  protected alternar(id: string, marcada: boolean): void {
    this.elegidas.update((lista) => (marcada ? [...lista, id] : lista.filter((x) => x !== id)));
  }

  protected async enviar(): Promise<void> {
    if (this.enviando()) return;
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      this.raiz.nativeElement.querySelector<HTMLElement>('.ng-invalid.mat-mdc-input-element')?.focus();
      return;
    }
    const v = this.formulario.getRawValue();
    const disponibles = this.disponibles().map((d) => d.id);
    const pasarelas = this.elegidas().filter((id) => disponibles.includes(id));
    const datos: NuevoPago = {
      concepto: v.concepto.trim(),
      monto: aCentimos(v.monto) ?? 0,
      moneda: v.moneda,
      expira_horas: v.vigencia === 'sin' ? null : (Number(v.vigencia) as 24 | 72 | 168),
      ...(v.referencia.trim() ? { referencia: v.referencia.trim() } : {}),
      ...(v.clienteNombre.trim() ? { cliente_nombre: v.clienteNombre.trim() } : {}),
      ...(v.clienteCorreo.trim() ? { cliente_correo: v.clienteCorreo.trim() } : {}),
      ...(pasarelas.length ? { pasarelas } : {}),
    };

    this.enviando.set(true);
    this.error.set(null);
    try {
      const pago = await this.pagos.crear(datos);
      await this.router.navigate(['/pagos', pago.id], { queryParams: { creado: 1 } });
    } catch (e) {
      this.error.set(mensajeError(e));
      this.enviando.set(false);
    }
  }
}
