import { Routes } from '@angular/router';

import { adminGuard, authGuard, invitadoGuard } from './core/guards/auth';

export const routes: Routes = [
  {
    path: 'ingreso',
    canActivate: [invitadoGuard],
    title: 'Ingresar',
    loadComponent: () => import('./paginas/ingreso/ingreso').then((m) => m.Ingreso),
  },
  {
    path: 'registro',
    canActivate: [invitadoGuard],
    title: 'Crear cuenta',
    loadComponent: () => import('./paginas/registro/registro').then((m) => m.Registro),
  },
  {
    path: 'pagar/:empresa/:codigo',
    title: 'Pagar',
    loadComponent: () => import('./paginas/pagar/pagar').then((m) => m.Pagar),
  },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./layout/shell/shell').then((m) => m.Shell),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'tablero' },
      {
        path: 'tablero',
        title: 'Tablero',
        data: {
          titulo: 'Tablero',
          descripcion: 'Aquí verás lo cobrado, los pendientes y los últimos cobros de tu empresa.',
        },
        loadComponent: () => import('./paginas/pendiente/pendiente').then((m) => m.Pendiente),
      },
      {
        path: 'pagos',
        children: [
          {
            path: '',
            title: 'Cobros',
            loadComponent: () => import('./paginas/pagos/lista/pagos-lista').then((m) => m.PagosLista),
          },
          {
            path: 'nuevo',
            title: 'Nuevo cobro',
            loadComponent: () => import('./paginas/pagos/nuevo/pago-nuevo').then((m) => m.PagoNuevo),
          },
          {
            path: ':id',
            title: 'Cobro',
            loadComponent: () =>
              import('./paginas/pagos/detalle/pago-detalle').then((m) => m.PagoDetalle),
          },
        ],
      },
      {
        path: 'pasarelas',
        children: [
          {
            path: '',
            title: 'Pasarelas',
            loadComponent: () =>
              import('./paginas/pasarelas/lista/pasarelas-lista').then((m) => m.PasarelasLista),
          },
          {
            path: ':pasarela/conectar',
            title: 'Conectar pasarela',
            canActivate: [adminGuard],
            loadComponent: () =>
              import('./paginas/pasarelas/conectar/conectar-pasarela').then(
                (m) => m.ConectarPasarela,
              ),
          },
        ],
      },
      {
        path: 'ajustes',
        title: 'Ajustes',
        data: {
          titulo: 'Ajustes',
          descripcion:
            'Aquí editarás los datos de tu empresa, el ambiente, los usuarios y tu cuenta.',
        },
        loadComponent: () => import('./paginas/pendiente/pendiente').then((m) => m.Pendiente),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
