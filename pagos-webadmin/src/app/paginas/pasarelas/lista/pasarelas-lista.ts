import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSlideToggleChange, MatSlideToggleModule } from '@angular/material/slide-toggle';
import { RouterLink } from '@angular/router';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { Ambiente } from '../../../core/modelos/empresa';
import { Moneda } from '../../../core/modelos/pago';
import { ConexionPasarela, EstadoConexion, PasarelaInfo } from '../../../core/modelos/pasarela';
import { AuthService } from '../../../core/servicios/auth';
import { PasarelasService } from '../../../core/servicios/pasarelas';
import { mensajeError } from '../../../core/utils/errores';
import { formatearFecha } from '../../../core/utils/fechas';
import { formatearMonto } from '../../../core/utils/montos';
import { iniciales } from '../../../core/utils/iniciales';
import {
  AMBIENTES,
  NOMBRE_AMBIENTE,
  NOMBRE_MONEDA,
  estadoConexion,
} from '../../../core/utils/pasarelas';

interface Detalle {
  etiqueta: string;
  valor: string;
  secreto: boolean;
}

interface Fila {
  clave: string;
  ambiente: Ambiente;
  nombre: string;
  conexion: ConexionPasarela | null;
  estado: EstadoConexion;
  detalles: Detalle[];
  monedas: string;
  validada: string;
}

interface Tarjeta {
  info: PasarelaInfo;
  iniciales: string;
  minimos: string;
  filas: Fila[];
}

@Component({
  selector: 'app-pasarelas-lista',
  imports: [
    RouterLink,
    MatButtonModule,
    MatProgressSpinnerModule,
    MatSlideToggleModule,
    Aviso,
    Icono,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './pasarelas-lista.html',
  styleUrl: './pasarelas-lista.scss',
})
export class PasarelasLista {
  private readonly servicio = inject(PasarelasService);
  private readonly auth = inject(AuthService);

  protected readonly modo = this.servicio.modo;
  protected readonly cargada = this.servicio.cargada;
  protected readonly cargando = this.servicio.cargando;
  protected readonly esAdmin = this.auth.esAdmin;
  protected readonly errorCarga = signal<string | null>(null);
  protected readonly ocupado = signal<string | null>(null);
  protected readonly confirmando = signal<string | null>(null);
  protected readonly mensajes = signal<Record<string, string>>({});

  protected readonly tarjetas = computed<Tarjeta[]>(() =>
    this.servicio.lista().map((info) => ({
      info,
      iniciales: iniciales(info.nombre),
      minimos: this.minimos(info),
      filas: AMBIENTES.map((ambiente) => this.fila(info, ambiente)),
    })),
  );

  protected readonly ambienteEmpresa = computed(() => this.auth.empresa()?.ambiente);

  constructor() {
    void this.cargar();
  }

  protected async cargar(): Promise<void> {
    this.errorCarga.set(null);
    try {
      await this.servicio.cargar();
    } catch (e) {
      this.errorCarga.set(mensajeError(e));
    }
  }

  protected async activar(
    fila: Fila,
    pasarela: string,
    evento: MatSlideToggleChange,
  ): Promise<void> {
    await this.ejecutar(fila.clave, async () => {
      try {
        await this.servicio.activar(pasarela, fila.ambiente, evento.checked);
      } catch (e) {
        evento.source.checked = !evento.checked;
        throw e;
      }
    });
  }

  protected async validar(fila: Fila, pasarela: string): Promise<void> {
    await this.ejecutar(fila.clave, async () => {
      await this.servicio.validar(pasarela, fila.ambiente);
    });
  }

  protected pedirConfirmacion(fila: Fila): void {
    this.confirmando.set(fila.clave);
  }

  protected cancelarConfirmacion(): void {
    this.confirmando.set(null);
  }

  protected async desconectar(fila: Fila, pasarela: string): Promise<void> {
    await this.ejecutar(fila.clave, async () => {
      await this.servicio.desconectar(pasarela, fila.ambiente);
    });
    this.confirmando.set(null);
  }

  private async ejecutar(clave: string, accion: () => Promise<void>): Promise<void> {
    if (this.ocupado()) return;
    this.ocupado.set(clave);
    this.mensajes.update((m) => ({ ...m, [clave]: '' }));
    try {
      await accion();
    } catch (e) {
      this.mensajes.update((m) => ({ ...m, [clave]: mensajeError(e) }));
    } finally {
      this.ocupado.set(null);
    }
  }

  private fila(info: PasarelaInfo, ambiente: Ambiente): Fila {
    const conexion = info.conexiones[ambiente];
    const detalles: Detalle[] = [];
    if (conexion) {
      for (const campo of info.campos) {
        const valor = campo.secreto ? conexion.pistas[campo.clave] : conexion.publico[campo.clave];
        if (valor) detalles.push({ etiqueta: campo.etiqueta, valor, secreto: campo.secreto });
      }
    }
    return {
      clave: `${info.id}/${ambiente}`,
      ambiente,
      nombre: NOMBRE_AMBIENTE[ambiente],
      conexion,
      estado: estadoConexion(conexion),
      detalles,
      monedas: conexion ? conexion.monedas.map((m) => NOMBRE_MONEDA[m]).join(' y ') : '',
      validada: formatearFecha(conexion?.validada_en),
    };
  }

  private minimos(info: PasarelaInfo): string {
    return (Object.entries(info.capacidades.minimos) as [Moneda, number][])
      .map(([moneda, centimos]) => formatearMonto(centimos, moneda))
      .join(' y ');
  }
}
