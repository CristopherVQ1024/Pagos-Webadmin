import { Clipboard } from '@angular/cdk/clipboard';
import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { RouterLink } from '@angular/router';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { PagoDetalle as Pago } from '../../../core/modelos/pago';
import { AuthService } from '../../../core/servicios/auth';
import { PagosService } from '../../../core/servicios/pagos';
import { mensajeError } from '../../../core/utils/errores';
import { formatearFecha } from '../../../core/utils/fechas';
import { formatearMonto } from '../../../core/utils/montos';
import {
  NOMBRE_ESTADO_INTENTO,
  NOMBRE_ESTADO_PAGO,
  nombrePasarela,
} from '../../../core/utils/pagos';
import { NOMBRE_AMBIENTE } from '../../../core/utils/pasarelas';

@Component({
  selector: 'app-pago-detalle',
  imports: [RouterLink, MatButtonModule, MatProgressSpinnerModule, Aviso, Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './pago-detalle.html',
  styleUrl: './pago-detalle.scss',
})
export class PagoDetalle {
  readonly id = input.required<string>();
  readonly creado = input<string>();

  private readonly servicio = inject(PagosService);
  private readonly auth = inject(AuthService);
  private readonly portapapeles = inject(Clipboard);

  protected readonly esAdmin = this.auth.esAdmin;
  protected readonly nombresEstado = NOMBRE_ESTADO_PAGO;
  protected readonly nombresIntento = NOMBRE_ESTADO_INTENTO;
  protected readonly nombresAmbiente = NOMBRE_AMBIENTE;
  protected readonly nombrePasarela = nombrePasarela;
  protected readonly monto = formatearMonto;
  protected readonly fecha = formatearFecha;

  protected readonly pago = signal<Pago | null>(null);
  protected readonly errorCarga = signal<string | null>(null);
  protected readonly errorAccion = signal<string | null>(null);
  protected readonly ocupado = signal(false);
  protected readonly confirmandoAnular = signal(false);
  protected readonly copiado = signal(false);

  // solo se comparte el enlace mientras el cliente todavia puede pagar
  protected readonly pagable = computed(() => {
    const p = this.pago();
    return !!p && (p.estado === 'pendiente' || p.estado === 'fallido') && !p.vencido;
  });
  protected readonly anulable = computed(() => {
    const p = this.pago();
    return !!p && (p.estado === 'pendiente' || p.estado === 'fallido');
  });
  protected readonly intentos = computed(() => [...(this.pago()?.intentos ?? [])].reverse());

  constructor() {
    effect(() => {
      void this.cargar(this.id());
    });
  }

  protected async cargar(id = this.id()): Promise<void> {
    this.errorCarga.set(null);
    try {
      this.pago.set(await this.servicio.ver(Number(id)));
    } catch (e) {
      this.errorCarga.set(mensajeError(e));
    }
  }

  protected copiar(texto: string): void {
    if (!this.portapapeles.copy(texto)) return;
    this.copiado.set(true);
    setTimeout(() => this.copiado.set(false), 2200);
  }

  protected async anular(): Promise<void> {
    await this.accion(() => this.servicio.anular(Number(this.id())));
    this.confirmandoAnular.set(false);
  }

  protected async marcarRevisado(): Promise<void> {
    await this.accion(() => this.servicio.marcarRevisado(Number(this.id())));
  }

  private async accion(hacer: () => Promise<Pago>): Promise<void> {
    if (this.ocupado()) return;
    this.ocupado.set(true);
    this.errorAccion.set(null);
    try {
      this.pago.set(await hacer());
    } catch (e) {
      this.errorAccion.set(mensajeError(e));
    } finally {
      this.ocupado.set(false);
    }
  }
}
