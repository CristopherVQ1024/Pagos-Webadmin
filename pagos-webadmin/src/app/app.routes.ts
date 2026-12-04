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
        title: 'Cobros',
        data: {
          titulo: 'Cobros',
          descripcion: 'Aquí crearás enlaces de pago y seguirás el estado de cada cobro.',
        },
        loadComponent: () => import('./paginas/pendiente/pendiente').then((m) => m.Pendiente),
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
