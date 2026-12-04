import { ChangeDetectionStrategy, Component, inject } from '@angular/core';

import { AuthService } from '../../core/servicios/auth';
import { AjustesCuenta } from './cuenta/ajustes-cuenta';
import { AjustesEmpresa } from './empresa/ajustes-empresa';
import { AjustesUsuarios } from './usuarios/ajustes-usuarios';

@Component({
  selector: 'app-ajustes',
  imports: [AjustesEmpresa, AjustesUsuarios, AjustesCuenta],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="cabecera">
      <h1>Ajustes</h1>
      <p>
        @if (esAdmin()) {
          Los datos de tu empresa, el ambiente en que cobras, quiénes entran al panel y tu cuenta.
        } @else {
          Los datos de tu empresa y tu cuenta. Solo un administrador puede cambiar la empresa y los usuarios.
        }
      </p>
    </header>
    <app-ajustes-empresa />
    @if (esAdmin()) {
      <app-ajustes-usuarios />
    }
    <app-ajustes-cuenta />
  `,
  styleUrl: './ajustes.scss',
})
export class Ajustes {
  protected readonly esAdmin = inject(AuthService).esAdmin;
}
