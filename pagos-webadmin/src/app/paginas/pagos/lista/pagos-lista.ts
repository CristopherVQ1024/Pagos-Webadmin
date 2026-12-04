import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { RouterLink } from '@angular/router';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { EstadoPago, PagoLista } from '../../../core/modelos/pago';
import { PagosService } from '../../../core/servicios/pagos';
import { mensajeError } from '../../../core/utils/errores';
import { formatearFecha } from '../../../core/utils/fechas';
import { formatearMonto } from '../../../core/utils/montos';
import { NOMBRE_ESTADO_PAGO, nombrePasarela } from '../../../core/utils/pagos';

const POR_PAGINA = 50;

@Component({
  selector: 'app-pagos-lista',
  imports: [
    FormsModule,
    RouterLink,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressSpinnerModule,
    Aviso,
    Icono,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './pagos-lista.html',
  styleUrl: './pagos-lista.scss',
})
export class PagosLista {
  private readonly servicio = inject(PagosService);

  protected readonly filtrosEstado: { valor: EstadoPago | null; etiqueta: string }[] = [
    { valor: null, etiqueta: 'Todos' },
    { valor: 'pendiente', etiqueta: 'Pendientes' },
    { valor: 'pagado', etiqueta: 'Pagados' },
    { valor: 'fallido', etiqueta: 'Fallidos' },
    { valor: 'anulado', etiqueta: 'Anulados' },
  ];
  protected readonly nombresEstado = NOMBRE_ESTADO_PAGO;
  protected readonly nombrePasarela = nombrePasarela;
  protected readonly monto = formatearMonto;
  protected readonly fecha = formatearFecha;

  protected readonly pagos = signal<PagoLista[]>([]);
  protected readonly estado = signal<EstadoPago | null>(null);
  protected readonly cargando = signal(false);
  protected readonly cargado = signal(false);
  protected readonly hayMas = signal(false);
  protected readonly error = signal<string | null>(null);
  protected buscar = '';
  private busquedaAplicada = '';

  constructor() {
    void this.cargar();
  }

  protected elegirEstado(estado: EstadoPago | null): void {
    if (estado === this.estado()) return;
    this.estado.set(estado);
    void this.cargar();
  }

  protected aplicarBusqueda(): void {
    const texto = this.buscar.trim();
    if (texto === this.busquedaAplicada) return;
    this.busquedaAplicada = texto;
    void this.cargar();
  }

  protected limpiarBusqueda(): void {
    this.buscar = '';
    this.aplicarBusqueda();
  }

  protected async cargar(mas = false): Promise<void> {
    if (this.cargando()) return;
    this.cargando.set(true);
    this.error.set(null);
    const ultimo = mas ? this.pagos().at(-1)?.id : undefined;
    try {
      const pagina = await this.servicio.listar({
        estado: this.estado() ?? undefined,
        buscar: this.busquedaAplicada || undefined,
        antes_de: ultimo,
        limit: POR_PAGINA,
      });
      this.pagos.set(mas ? [...this.pagos(), ...pagina] : pagina);
      this.hayMas.set(pagina.length === POR_PAGINA);
      this.cargado.set(true);
    } catch (e) {
      this.error.set(mensajeError(e));
    } finally {
      this.cargando.set(false);
    }
  }
}
