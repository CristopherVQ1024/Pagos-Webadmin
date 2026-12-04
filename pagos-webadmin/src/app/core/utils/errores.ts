import { HttpErrorResponse } from '@angular/common/http';
import { TimeoutError } from 'rxjs';

export function mensajeError(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    if (error.status === 0) return 'No se pudo conectar con el servidor. Inténtalo de nuevo.';
    return error.error?.error ?? 'Ocurrió un error. Inténtalo de nuevo.';
  }
  if (error instanceof TimeoutError)
    return 'El servidor tardó demasiado en responder. Inténtalo de nuevo.';
  return error instanceof Error ? error.message : 'Ocurrió un error. Inténtalo de nuevo.';
}
