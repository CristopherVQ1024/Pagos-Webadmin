import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { RouterLink } from '@angular/router';

import { Aviso } from '../../compartido/aviso/aviso';
import { Icono } from '../../compartido/icono/icono';
import { Moneda } from '../../core/modelos/pago';
import { FiltrosResumen, Montos, Resumen } from '../../core/modelos/resumen';
import { AuthService } from '../../core/servicios/auth';
import { ResumenService } from '../../core/servicios/resumen';
import { mensajeError } from '../../core/utils/errores';
import { formatearFecha } from '../../core/utils/fechas';
import { formatearMonto } from '../../core/utils/montos';
import { NOMBRE_ESTADO_PAGO, nombrePasarela } from '../../core/utils/pagos';

type Periodo = 'hoy' | 'semana' | 'mes' | 'todo';

const PERIODOS: { valor: Periodo; etiqueta: string }[] = [
  { valor: 'hoy', etiqueta: 'Hoy' },
  { valor: 'semana', etiqueta: 'Últimos 7 días' },
  { valor: 'mes', etiqueta: 'Este mes' },
  { valor: 'todo', etiqueta: 'Todo' },
];

const MONEDAS: Moneda[] = ['PEN', 'USD'];

function dia(fecha: Date): string {
  const dos = (n: number) => String(n).padStart(2, '0');
  return `${fecha.getFullYear()}-${dos(fecha.getMonth() + 1)}-${dos(fecha.getDate())}`;
}

function rango(periodo: Periodo): FiltrosResumen {
  const hoy = new Date();
  switch (periodo) {
    case 'hoy':
      return { desde: dia(hoy), hasta: dia(hoy) };
    case 'semana':
      return { desde: dia(new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() - 6)), hasta: dia(hoy) };
    case 'mes':
      return { desde: dia(new Date(hoy.getFullYear(), hoy.getMonth(), 1)), hasta: dia(hoy) };
    default:
      return {};
  }
}

@Component({
  selector: 'app-tablero',
  imports: [RouterLink, MatButtonModule, MatProgressSpinnerModule, Aviso, Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './tablero.html',
  styleUrl: './tablero.scss',
})
export class Tablero implements OnInit {
  private readonly servicio = inject(ResumenService);
  private readonly auth = inject(AuthService);
  private pedido = 0;

  protected readonly periodos = PERIODOS;
  protected readonly nombresEstado = NOMBRE_ESTADO_PAGO;
  protected readonly nombrePasarela = nombrePasarela;
  protected readonly fecha = formatearFecha;
  protected readonly usuario = this.auth.usuario;
  protected readonly empresa = this.auth.empresa;

  protected readonly periodo = signal<Periodo>('mes');
  protected readonly resumen = signal<Resumen | null>(null);
  protected readonly cargando = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly saludo = computed(() => {
    const hora = new Date().getHours();
    const nombre = this.usuario()?.nombre.split(/\s+/)[0] ?? '';
    const parte = hora < 12 ? 'Buenos días' : hora < 19 ? 'Buenas tardes' : 'Buenas noches';
    return nombre ? `${parte}, ${nombre}` : parte;
  });

  protected readonly totalCobros = computed(() => {
    const r = this.resumen();
    return r ? Object.values(r.por_estado).reduce((suma, e) => suma + e.cantidad, 0) : 0;
  });

  // sin ningun cobro en la empresa se muestran los primeros pasos en vez de numeros en cero
  protected readonly sinCobros = computed(() => {
    const r = this.resumen();
    return !!r && r.ultimos.length === 0;
  });

  async ngOnInit(): Promise<void> {
    await this.cargar();
  }

  protected async elegir(periodo: Periodo): Promise<void> {
    if (periodo === this.periodo()) return;
    this.periodo.set(periodo);
    await this.cargar();
  }

  protected async cargar(): Promise<void> {
    const pedido = ++this.pedido;
    this.cargando.set(true);
    this.error.set(null);
    try {
      const resumen = await this.servicio.ver(rango(this.periodo()));
      if (pedido === this.pedido) this.resumen.set(resumen);
    } catch (e) {
      if (pedido === this.pedido) this.error.set(mensajeError(e));
    } finally {
      if (pedido === this.pedido) this.cargando.set(false);
    }
  }

  // solo las monedas con movimiento, o soles en cero si no hay ninguna
  protected montos(m: Record<Moneda, number>): string[] {
    const usadas = MONEDAS.filter((moneda) => m[moneda] > 0);
    return (usadas.length ? usadas : (['PEN'] as Moneda[])).map((moneda) => formatearMonto(m[moneda], moneda));
  }

  protected monto(centimos: number, moneda: Moneda): string {
    return formatearMonto(centimos, moneda);
  }

  protected cantidad(m: Montos, singular: string, plural: string): string {
    return `${m.cantidad} ${m.cantidad === 1 ? singular : plural}`;
  }
}
