import { Location } from '@angular/common';
import {
  CUSTOM_ELEMENTS_SCHEMA,
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  ElementRef,
  OnInit,
  computed,
  inject,
  input,
  signal,
} from '@angular/core';
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';

import { Aviso } from '../../compartido/aviso/aviso';
import { Icono } from '../../compartido/icono/icono';
import {
  CheckoutCulqi,
  CheckoutNiubiz,
  CheckoutPaypal,
  CheckoutSimulado,
  PagoPublico,
  RespuestaConfirmar,
  RespuestaIntento,
} from '../../core/modelos/publico';
import { PublicoService } from '../../core/servicios/publico';
import { ScriptsService } from '../../core/servicios/scripts';
import { mensajeError } from '../../core/utils/errores';
import { formatearFecha } from '../../core/utils/fechas';
import { formatearMonto } from '../../core/utils/montos';
import { nombrePasarela } from '../../core/utils/pagos';

// lo minimo que usamos de los scripts de cada pasarela
interface InstanciaCulqi {
  token?: { id: string };
  error?: { user_message?: string; merchant_message?: string };
  culqi: () => void;
  open: () => void;
  close?: () => void;
}
interface SesionPaypal {
  start: (opciones: { presentationMode: string }, orden: Promise<{ orderId: string }>) => Promise<void>;
}
interface VentanaPasarelas {
  CulqiCheckout?: new (llave: string, config: unknown) => InstanciaCulqi;
  VisanetCheckout?: { configure: (config: unknown) => void; open: () => void };
  paypal?: {
    createInstance: (config: unknown) => Promise<{
      findEligibleMethods: (o: { currencyCode: string }) => Promise<{ isEligible: (m: string) => boolean }>;
      createPayPalOneTimePaymentSession: (o: {
        onApprove: (d: { orderId: string }) => Promise<void>;
        onCancel: () => void;
        onError: (e: unknown) => void;
      }) => SesionPaypal;
    }>;
  };
}

type Fase = 'elegir' | 'preparando' | 'pasarela' | 'confirmando';

interface Activo {
  intento: number;
  pasarela: string;
  simulado: CheckoutSimulado | null;
}

const ESPERA_CONSULTA = 3000;
const MAX_CONSULTAS = 40;
const VENTANA = window as unknown as VentanaPasarelas;

@Component({
  selector: 'app-pagar',
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressSpinnerModule,
    Aviso,
    Icono,
  ],
  schemas: [CUSTOM_ELEMENTS_SCHEMA],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './pagar.html',
  styleUrl: './pagar.scss',
})
export class Pagar implements OnInit {
  readonly empresa = input.required<string>();
  readonly codigo = input.required<string>();
  readonly intento = input<string>();

  private readonly publico = inject(PublicoService);
  private readonly scripts = inject(ScriptsService);
  private readonly location = inject(Location);
  private readonly raiz = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly destruido = signal(false);
  private espera: ReturnType<typeof setTimeout> | null = null;
  private consultas = 0;
  private culqi: InstanciaCulqi | null = null;
  private sesionPaypal: { sesion: SesionPaypal; orden: string } | null = null;

  protected readonly monto = formatearMonto;
  protected readonly fecha = formatearFecha;
  protected readonly nombrePasarela = nombrePasarela;

  protected readonly pago = signal<PagoPublico | null>(null);
  protected readonly errorCarga = signal<string | null>(null);
  protected readonly fase = signal<Fase>('elegir');
  protected readonly elegida = signal<string | null>(null);
  protected readonly mensaje = signal<string | null>(null);
  protected readonly activo = signal<Activo | null>(null);
  protected readonly paypalListo = signal(false);
  protected readonly correo = new FormControl('', {
    nonNullable: true,
    validators: [Validators.required, Validators.email, Validators.maxLength(190)],
  });

  protected readonly vista = computed(() => {
    const p = this.pago();
    if (!p) return 'cargando';
    if (p.estado === 'pagado') return 'pagado';
    if (p.estado === 'anulado') return 'anulado';
    if (p.vencido) return 'vencido';
    const estado = p.intento?.estado;
    if (estado === 'procesando') return 'procesando';
    if (estado === 'desconocido') return 'desconocido';
    return 'pagable';
  });

  // mensaje del ultimo intento que no termino en pago
  protected readonly resultadoPrevio = computed(() => {
    const i = this.pago()?.intento;
    if (!i) return null;
    if (i.estado === 'rechazado' || i.estado === 'error') {
      return i.mensaje ?? 'No se pudo completar el pago. Puedes intentarlo de nuevo.';
    }
    if (i.estado === 'iniciado' && i.accion) {
      return 'Tu banco pidió una verificación adicional que esta página todavía no puede mostrar. Prueba con otra tarjeta u otro medio de pago.';
    }
    return null;
  });

  constructor() {
    inject(DestroyRef).onDestroy(() => {
      this.destruido.set(true);
      if (this.espera) clearTimeout(this.espera);
    });
  }

  async ngOnInit(): Promise<void> {
    const intento = Number(this.intento());
    await this.cargar(Number.isInteger(intento) && intento > 0 ? intento : null);
  }

  protected async cargar(intento = this.pago()?.intento?.id ?? null): Promise<void> {
    this.errorCarga.set(null);
    try {
      const pago = await this.publico.ver(this.codigo(), intento);
      this.pago.set(pago);
      if (pago.pasarelas.length === 1 && !this.elegida()) this.elegida.set(pago.pasarelas[0].id);
      this.vigilar();
    } catch (e) {
      this.errorCarga.set(mensajeError(e));
    }
  }

  protected elegir(id: string): void {
    this.elegida.set(id);
    this.mensaje.set(null);
  }

  protected async continuar(): Promise<void> {
    const pago = this.pago();
    const pasarela = this.elegida();
    if (!pago || this.fase() !== 'elegir') return;
    if (!pasarela) {
      this.mensaje.set('Elige cómo quieres pagar.');
      return;
    }
    if (this.correo.invalid) {
      this.correo.markAsTouched();
      this.raiz.nativeElement.querySelector<HTMLElement>('input[type="email"]')?.focus();
      return;
    }

    this.fase.set('preparando');
    this.mensaje.set(null);
    this.paypalListo.set(false);
    let respuesta: RespuestaIntento;
    try {
      respuesta = await this.publico.crearIntento(pago.codigo, pasarela, this.correo.value.trim());
    } catch (e) {
      this.fallo(mensajeError(e));
      return;
    }

    const { intento, checkout } = respuesta;
    this.activo.set({ intento: intento.id, pasarela, simulado: checkout.simulado ? checkout : null });
    this.recordarIntento(intento.id);

    try {
      if (checkout.simulado) {
        this.fase.set('pasarela');
      } else if (pasarela === 'culqi') {
        await this.abrirCulqi(checkout as CheckoutCulqi, intento.id);
      } else if (pasarela === 'niubiz') {
        await this.abrirNiubiz(checkout as CheckoutNiubiz);
      } else if (pasarela === 'paypal') {
        await this.prepararPaypal(checkout as CheckoutPaypal, intento.id);
      } else {
        this.fallo('Este medio de pago todavía no se puede usar en esta página.');
      }
    } catch (e) {
      this.fallo(mensajeError(e));
    }
  }

  protected otroMedio(): void {
    this.culqi?.close?.();
    this.activo.set(null);
    this.paypalListo.set(false);
    this.fase.set('elegir');
  }

  protected reabrir(): void {
    if (this.culqi) this.culqi.open();
    else VENTANA.VisanetCheckout?.open();
  }

  // modo simulado: el token elige el resultado, el retorno se envia como lo haria la pasarela
  protected simular(token: string): void {
    const activo = this.activo();
    const checkout = activo?.simulado;
    if (!activo || !checkout) return;
    if (checkout.flujo === 'retorno') {
      this.fase.set('confirmando');
      this.enviarFormulario(checkout.url_retorno, { token });
      return;
    }
    void this.confirmar(activo.intento, token);
  }

  protected pagarConPaypal(): void {
    const datos = this.sesionPaypal;
    if (!datos) return;
    // start se llama dentro del clic para que el navegador permita abrir la ventana de PayPal
    datos.sesion
      .start({ presentationMode: 'auto' }, Promise.resolve({ orderId: datos.orden }))
      .catch((e: unknown) => this.mensaje.set(mensajeError(e)));
  }

  private async abrirCulqi(checkout: CheckoutCulqi, intento: number): Promise<void> {
    await this.scripts.cargar(checkout.script);
    const Clase = VENTANA.CulqiCheckout;
    if (!Clase) throw new Error('No se pudo iniciar el formulario de Culqi.');
    const culqi = new Clase(checkout.llave_publica, {
      settings: { title: checkout.titulo, currency: checkout.moneda, amount: checkout.monto },
      client: { email: checkout.correo },
      options: {
        lang: 'auto',
        installments: false,
        modal: true,
        paymentMethods: { tarjeta: true, yape: false, billetera: false, bancaMovil: false, agente: false, cuotealo: false },
      },
      appearance: { menuType: 'select', buttonCardPayText: 'Pagar' },
    });
    culqi.culqi = () => {
      if (culqi.token?.id) {
        culqi.close?.();
        void this.confirmar(intento, culqi.token.id);
      } else if (culqi.error) {
        this.mensaje.set(culqi.error.user_message ?? culqi.error.merchant_message ?? 'Culqi no pudo leer la tarjeta.');
      }
    };
    this.culqi = culqi;
    this.fase.set('pasarela');
    culqi.open();
  }

  private async abrirNiubiz(checkout: CheckoutNiubiz): Promise<void> {
    await this.scripts.cargar(checkout.script);
    const niubiz = VENTANA.VisanetCheckout;
    if (!niubiz) throw new Error('No se pudo iniciar el formulario de Niubiz.');
    this.culqi = null;
    // Niubiz envia el resultado por formulario a la direccion de retorno, que vuelve a esta pagina
    niubiz.configure({
      sessiontoken: checkout.session_key,
      channel: 'web',
      merchantid: checkout.merchant_id,
      purchasenumber: checkout.purchase_number,
      amount: checkout.monto,
      expirationminutes: String(checkout.expiracion_minutos),
      timeouturl: checkout.url_timeout,
      merchantname: checkout.comercio,
      formbuttoncolor: '#0b5d4f',
      action: checkout.url_retorno,
    });
    this.fase.set('pasarela');
    niubiz.open();
  }

  private async prepararPaypal(checkout: CheckoutPaypal, intento: number): Promise<void> {
    await this.scripts.cargar(checkout.script);
    const paypal = VENTANA.paypal;
    if (!paypal) throw new Error('No se pudo iniciar PayPal.');
    const sdk = await paypal.createInstance({
      clientId: checkout.client_id,
      components: ['paypal-payments'],
      pageType: 'checkout',
    });
    const metodos = await sdk.findEligibleMethods({ currencyCode: checkout.moneda });
    if (!metodos.isEligible('paypal')) throw new Error('PayPal no está disponible para este pago.');
    const sesion = sdk.createPayPalOneTimePaymentSession({
      onApprove: async ({ orderId }) => this.confirmar(intento, orderId),
      onCancel: () => this.mensaje.set('Cerraste PayPal sin pagar. Puedes intentarlo de nuevo.'),
      onError: (e) => this.mensaje.set(mensajeError(e)),
    });
    this.culqi = null;
    this.sesionPaypal = { sesion, orden: checkout.order_id };
    this.paypalListo.set(true);
    this.fase.set('pasarela');
  }

  private async confirmar(intento: number, token: string): Promise<void> {
    const pago = this.pago();
    if (!pago || this.fase() === 'confirmando') return;
    this.fase.set('confirmando');
    this.mensaje.set(null);
    try {
      this.aplicar(await this.publico.confirmar(pago.codigo, intento, token));
    } catch (e) {
      this.fallo(mensajeError(e));
      await this.cargar(intento);
    }
  }

  private aplicar(r: RespuestaConfirmar): void {
    this.pago.set({ ...r.pago, intento: r.intento });
    this.activo.set(null);
    this.paypalListo.set(false);
    this.fase.set('elegir');
    this.vigilar();
  }

  private fallo(mensaje: string): void {
    this.mensaje.set(mensaje);
    this.activo.set(null);
    this.paypalListo.set(false);
    this.fase.set('elegir');
  }

  // mientras el intento siga procesando se vuelve a consultar cada pocos segundos
  private vigilar(): void {
    if (this.espera) clearTimeout(this.espera);
    if (this.vista() !== 'procesando' || this.consultas >= MAX_CONSULTAS || this.destruido()) return;
    this.espera = setTimeout(() => {
      this.consultas++;
      void this.cargar();
    }, ESPERA_CONSULTA);
  }

  private recordarIntento(id: number): void {
    this.location.replaceState(`/pagar/${this.empresa()}/${this.codigo()}`, `intento=${id}`);
  }

  private enviarFormulario(accion: string, campos: Record<string, string>): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = accion;
    for (const [nombre, valor] of Object.entries(campos)) {
      const campo = document.createElement('input');
      campo.type = 'hidden';
      campo.name = nombre;
      campo.value = valor;
      form.appendChild(campo);
    }
    document.body.appendChild(form);
    form.submit();
  }
}
