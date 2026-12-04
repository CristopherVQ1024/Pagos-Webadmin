import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

import { AuthService } from '../servicios/auth';

export const authGuard: CanActivateFn = () => {
  return inject(AuthService).vigente() ? true : inject(Router).createUrlTree(['/ingreso']);
};

export const invitadoGuard: CanActivateFn = () => {
  return inject(AuthService).vigente() ? inject(Router).createUrlTree(['/']) : true;
};

export const adminGuard: CanActivateFn = () => {
  return inject(AuthService).esAdmin() ? true : inject(Router).createUrlTree(['/']);
};
