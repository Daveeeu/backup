import { Routes } from '@angular/router';
import { authChildGuard, authGuard } from './core/auth/auth.guard';
import { guestGuard } from './core/auth/guest.guard';

export const routes: Routes = [
  {
    path: '',
    title: 'Backup Platform Console',
    loadComponent: () =>
      import('./features/public/landing/landing.page').then(
        (module) => module.LandingPageComponent,
      ),
  },
  {
    path: 'auth',
    canMatch: [guestGuard],
    loadChildren: () =>
      import('./features/auth/auth.routes').then(
        (module) => module.AUTH_ROUTES,
      ),
  },
  {
    path: 'app',
    canMatch: [authGuard],
    canActivateChild: [authChildGuard],
    loadComponent: () =>
      import('./core/layout/app-shell.component').then(
        (module) => module.AppShellComponent,
      ),
    loadChildren: () =>
      import('./features/app/app.routes').then((module) => module.APP_ROUTES),
  },
  {
    path: '404',
    title: 'Not Found | Backup Platform Console',
    loadComponent: () =>
      import('./features/public/not-found/not-found.page').then(
        (module) => module.NotFoundPageComponent,
      ),
  },
  {
    path: '**',
    redirectTo: '/404',
  },
];
