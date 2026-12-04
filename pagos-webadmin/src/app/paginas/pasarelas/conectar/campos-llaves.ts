import { ChangeDetectionStrategy, Component, input, signal } from '@angular/core';
import {
  AbstractControl,
  FormControl,
  FormGroup,
  ReactiveFormsModule,
  ValidationErrors,
  ValidatorFn,
} from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

import { Icono } from '../../../compartido/icono/icono';
import { CampoPasarela, ConexionPasarela } from '../../../core/modelos/pasarela';

export type FormularioLlaves = FormGroup<Record<string, FormControl<string>>>;

function obligatorio(): ValidatorFn {
  return (control: AbstractControl): ValidationErrors | null =>
    String(control.value ?? '').trim() === '' ? { requerido: true } : null;
}

function conPatron(patron: string): ValidatorFn {
  let expresion: RegExp | null = null;
  try {
    expresion = new RegExp(patron);
  } catch {
    expresion = null;
  }
  return (control: AbstractControl): ValidationErrors | null => {
    const valor = String(control.value ?? '').trim();
    return valor !== '' && expresion && !expresion.test(valor) ? { formato: true } : null;
  };
}

export function crearFormularioLlaves(
  campos: CampoPasarela[],
  conexion: ConexionPasarela | null,
): FormularioLlaves {
  const controles: Record<string, FormControl<string>> = {};
  for (const campo of campos) {
    const guardada = campo.secreto && !!conexion?.pistas[campo.clave];
    const validadores: ValidatorFn[] = [];
    if (campo.obligatorio && !guardada) validadores.push(obligatorio());
    if (campo.patron) validadores.push(conPatron(campo.patron));
    const inicial = campo.secreto ? '' : (conexion?.publico[campo.clave] ?? '');
    controles[campo.clave] = new FormControl(inicial, {
      nonNullable: true,
      validators: validadores,
    });
  }
  return new FormGroup(controles);
}

export function liberarSecretos(campos: CampoPasarela[], formulario: FormularioLlaves): void {
  for (const campo of campos) {
    if (!campo.secreto) continue;
    const control = formulario.controls[campo.clave];
    control.setValidators(campo.patron ? [conPatron(campo.patron)] : []);
    control.setValue('');
    control.markAsUntouched();
  }
}

export function valoresLlaves(
  campos: CampoPasarela[],
  formulario: FormularioLlaves,
): Record<string, string> {
  const valores: Record<string, string> = {};
  for (const campo of campos) {
    const valor = formulario.controls[campo.clave].value.trim();
    if (valor !== '' || !campo.secreto) valores[campo.clave] = valor;
  }
  return valores;
}

@Component({
  selector: 'app-campos-llaves',
  imports: [ReactiveFormsModule, MatButtonModule, MatFormFieldModule, MatInputModule, Icono],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './campos-llaves.html',
  styleUrl: './campos-llaves.scss',
})
export class CamposLlaves {
  readonly campos = input.required<CampoPasarela[]>();
  readonly formulario = input.required<FormularioLlaves>();
  readonly conexion = input<ConexionPasarela | null>(null);

  protected readonly visibles = signal<Record<string, boolean>>({});

  protected control(clave: string): FormControl<string> {
    return this.formulario().controls[clave];
  }

  protected pista(campo: CampoPasarela): string | null {
    return campo.secreto ? (this.conexion()?.pistas[campo.clave] ?? null) : null;
  }

  protected alternar(clave: string): void {
    this.visibles.update((v) => ({ ...v, [clave]: !v[clave] }));
  }
}
