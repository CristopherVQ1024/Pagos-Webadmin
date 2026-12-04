import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError, timeout } from 'rxjs';

import { environment } from '../../../environments/environment';
import { AuthService } from '../servicios/auth';

export const authInterceptor: HttpInterceptorFn = (peticion, siguiente) => {
  if (!peticion.url.startsWith(`${environment.apiUrl}/`)) return siguiente(peticion);

  const consulta = peticion.method === 'GET' && peticion.responseType === 'json';

  if (peticion.url.startsWith(`${environment.apiUrl}/publico/`)) {
    return consulta ? siguiente(peticion).pipe(timeout(30000)) : siguiente(peticion);
  }

  const auth = inject(AuthService);
  const token = auth.token();
  const conToken =
    token && !peticion.headers.has('Authorization')
      ? peticion.clone({ setHeaders: { Authorization: `Bearer ${token}` } })
      : peticion;

  const respuesta = consulta ? siguiente(conToken).pipe(timeout(30000)) : siguiente(conToken);

  return respuesta.pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401 && token && auth.token() === token) {
        auth.sesionRechazada(token, peticion, error);
      }
      return throwError(() => error);
    }),
  );
};
