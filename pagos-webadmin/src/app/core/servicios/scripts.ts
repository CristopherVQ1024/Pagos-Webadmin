import { DOCUMENT } from '@angular/common';
import { Injectable, inject } from '@angular/core';

import { environment } from '../../../environments/environment';

// carga una sola vez el script de una pasarela, y solo si su dominio esta en la lista permitida
@Injectable({ providedIn: 'root' })
export class ScriptsService {
  private readonly documento = inject(DOCUMENT);
  private readonly cargados = new Map<string, Promise<void>>();

  cargar(url: string): Promise<void> {
    let direccion: URL;
    try {
      direccion = new URL(url);
    } catch {
      return Promise.reject(new Error('La dirección del medio de pago no es válida.'));
    }
    if (direccion.protocol !== 'https:' || !environment.scriptsPermitidos.includes(direccion.hostname)) {
      return Promise.reject(new Error('Este medio de pago no está permitido en esta página.'));
    }

    let carga = this.cargados.get(direccion.href);
    if (!carga) {
      carga = new Promise<void>((resolver, rechazar) => {
        const script = this.documento.createElement('script');
        script.src = direccion.href;
        script.async = true;
        script.onload = () => resolver();
        script.onerror = () => {
          this.cargados.delete(direccion.href);
          script.remove();
          rechazar(new Error('No se pudo cargar el medio de pago. Revisa tu conexión e inténtalo de nuevo.'));
        };
        this.documento.body.appendChild(script);
      });
      this.cargados.set(direccion.href, carga);
    }
    return carga;
  }
}
