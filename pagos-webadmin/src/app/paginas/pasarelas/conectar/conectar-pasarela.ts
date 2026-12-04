import { HttpErrorResponse } from '@angular/common/http';
import { Clipboard } from '@angular/cdk/clipboard';
import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  computed,
  effect,
  inject,
  input,
  signal,
  untracked,
  viewChild,
} from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatStepper, MatStepperModule } from '@angular/material/stepper';
import { RouterLink } from '@angular/router';

import { Aviso } from '../../../compartido/aviso/aviso';
import { Icono } from '../../../compartido/icono/icono';
import { Ambiente } from '../../../core/modelos/empresa';
import { EstadoValidacion } from '../../../core/modelos/pasarela';
import { AuthService } from '../../../core/servicios/auth';
import { PasarelasService } from '../../../core/servicios/pasarelas';
import { mensajeError } from '../../../core/utils/errores';
import {
  AMBIENTES,
  NOMBRE_AMBIENTE,
  NOMBRE_MONEDA,
  esAmbiente,
} from '../../../core/utils/pasarelas';
import {
  CamposLlaves,
  crearFormularioLlaves,
  liberarSecretos,
  valoresLlaves,
} from './campos-llaves';

const DESCRIPCION_AMBIENTE: Record<Ambiente, string> = {
  pruebas: 'Para ensayar sin dinero real. Usa las llaves de pruebas.',
  produccion: 'Para cobrar de verdad. Usa las llaves de producción.',
};

@Component({
  selector: 'app-conectar-pasarela',
  imports: [
    RouterLink,
    MatButtonModule,
    MatProgressSpinnerModule,
    MatStepperModule,
    Aviso,
    Icono,
    CamposLlaves,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './conectar-pasarela.html',
  styleUrl: './conectar-pasarela.scss',
})
export class ConectarPasarela implements OnInit {
  readonly pasarela = input.required<string>();
  readonly ambiente = input<string>();

  private readonly servicio = inject(PasarelasService);
  private readonly auth = inject(AuthService);
  private readonly portapapeles = inject(Clipboard);
  private readonly stepper = viewChild(MatStepper);

  protected readonly ambientes = AMBIENTES;
  protected readonly nombres = NOMBRE_AMBIENTE;
  protected readonly descripciones = DESCRIPCION_AMBIENTE;
  protected readonly modo = this.servicio.modo;

  protected readonly listo = signal(false);
  protected readonly errorCarga = signal<string | null>(null);
  protected readonly pasoInicial = signal(0);
  protected readonly elegido = signal<Ambiente | null>(null);
  protected readonly validacion = signal<EstadoValidacion>('inactiva');
  protected readonly mensaje = signal<string | null>(null);
  protected readonly valido = signal(false);
  protected readonly copiado = signal(false);

  protected readonly info = computed(
    () => this.servicio.lista().find((p) => p.id === this.pasarela()) ?? null,
  );
  protected readonly campos = computed(() => this.info()?.campos ?? null);
  protected readonly ambienteSel = computed<Ambiente>(() => {
    const elegido = this.elegido();
    if (elegido) return elegido;
    const pedido = this.ambiente();
    return esAmbiente(pedido) ? pedido : (this.auth.empresa()?.ambiente ?? 'pruebas');
  });

  protected readonly conexion = computed(() => this.info()?.conexiones[this.ambienteSel()] ?? null);
  protected readonly textoAmbiente = computed(() =>
    this.ambienteSel() === 'pruebas' ? 'de pruebas' : 'de producción',
  );
  protected readonly monedas = computed(() =>
    (this.conexion()?.monedas ?? []).map((m) => NOMBRE_MONEDA[m]).join(' y '),
  );

  protected readonly formulario = computed(() => {
    const campos = this.campos();
    this.ambienteSel();
    return campos ? crearFormularioLlaves(campos, untracked(this.conexion)) : null;
  });

  constructor() {
    effect((alLimpiar) => {
      const formulario = this.formulario();
      if (!formulario) return;
      this.valido.set(formulario.valid);
      const suscripcion = formulario.statusChanges.subscribe(() =>
        this.valido.set(formulario.valid),
      );
      alLimpiar(() => suscripcion.unsubscribe());
    });
  }

  async ngOnInit(): Promise<void> {
    await this.cargar();
  }

  protected async cargar(): Promise<void> {
    this.errorCarga.set(null);
    try {
      if (!this.servicio.cargada()) await this.servicio.cargar();
      const pedido = this.ambiente();
      if (esAmbiente(pedido) && this.info()?.conexiones[pedido]) this.pasoInicial.set(1);
      this.listo.set(true);
    } catch (e) {
      this.errorCarga.set(mensajeError(e));
    }
  }

  protected elegir(ambiente: Ambiente): void {
    if (ambiente === this.ambienteSel()) return;
    this.elegido.set(ambiente);
    this.validacion.set('inactiva');
    this.mensaje.set(null);
  }

  protected async validarLlaves(): Promise<void> {
    const formulario = this.formulario();
    const stepper = this.stepper();
    if (!formulario || !stepper) return;
    if (formulario.invalid) {
      formulario.markAllAsTouched();
      return;
    }
    stepper.next();
    await this.enviar();
  }

  protected async enviar(): Promise<void> {
    const info = this.info();
    const formulario = this.formulario();
    if (!info || !formulario || this.validacion() === 'validando') return;
    if (formulario.invalid) {
      formulario.markAllAsTouched();
      this.validacion.set('rechazada');
      this.mensaje.set('Revisa las llaves, hay datos que faltan o no tienen el formato correcto.');
      return;
    }
    this.validacion.set('validando');
    this.mensaje.set(null);
    try {
      await this.servicio.conectar(
        info.id,
        this.ambienteSel(),
        valoresLlaves(info.campos, formulario),
      );
      liberarSecretos(info.campos, formulario);
      this.validacion.set('valida');
    } catch (e) {
      const caida = e instanceof HttpErrorResponse && (e.status === 0 || e.status >= 500);
      this.validacion.set(caida ? 'caida' : 'rechazada');
      this.mensaje.set(mensajeError(e));
    }
  }

  protected copiar(texto: string): void {
    if (!this.portapapeles.copy(texto)) return;
    this.copiado.set(true);
    setTimeout(() => this.copiado.set(false), 2200);
  }
}
