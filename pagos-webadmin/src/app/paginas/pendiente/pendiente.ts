import { ChangeDetectionStrategy, Component, input } from '@angular/core';

@Component({
  selector: 'app-pendiente',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="cabecera">
      <h1>{{ titulo() }}</h1>
      <p>{{ descripcion() }}</p>
    </header>
    <p class="nota">Esta sección todavía no está disponible.</p>
  `,
  styleUrl: './pendiente.scss',
})
export class Pendiente {
  readonly titulo = input('');
  readonly descripcion = input('');
}
