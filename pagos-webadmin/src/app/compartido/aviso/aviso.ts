import { ChangeDetectionStrategy, Component, input } from '@angular/core';

import { Icono } from '../icono/icono';

@Component({
  selector: 'app-aviso',
  imports: [Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '[attr.role]': 'tono() === "error" ? "alert" : "status"', '[class]': '"tono-" + tono()' },
  template: `
    <app-icono [nombre]="tono() === 'error' ? 'alerta' : 'info'" />
    <div class="texto"><ng-content /></div>
  `,
  styleUrl: './aviso.scss',
})
export class Aviso {
  readonly tono = input<'error' | 'info'>('info');
}
