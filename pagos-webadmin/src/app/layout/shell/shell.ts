import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { MatMenuModule } from '@angular/material/menu';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';

import { AuthService } from '../../core/servicios/auth';
import { iniciales } from '../../core/utils/iniciales';
import { Icono, NombreIcono } from '../../compartido/icono/icono';

interface EnlaceNav {
  ruta: string;
  etiqueta: string;
  icono: NombreIcono;
}

@Component({
  selector: 'app-shell',
  imports: [RouterLink, RouterLinkActive, RouterOutlet, MatMenuModule, Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
})
export class Shell {
  protected readonly auth = inject(AuthService);

  protected readonly enlaces: EnlaceNav[] = [
    { ruta: '/tablero', etiqueta: 'Tablero', icono: 'tablero' },
    { ruta: '/pagos', etiqueta: 'Cobros', icono: 'cobros' },
    { ruta: '/pasarelas', etiqueta: 'Pasarelas', icono: 'pasarelas' },
    { ruta: '/ajustes', etiqueta: 'Ajustes', icono: 'ajustes' },
  ];

  protected readonly iniciales = computed(() => iniciales(this.auth.usuario()?.nombre ?? this.auth.usuario()?.correo));
  protected readonly enPruebas = computed(() => this.auth.empresa()?.ambiente === 'pruebas');
}
