import { ChangeDetectionStrategy, Component } from '@angular/core';

import { Icono } from '../../compartido/icono/icono';

@Component({
  selector: 'app-acceso',
  imports: [Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './acceso.html',
  styleUrl: './acceso.scss',
})
export class Acceso {}
