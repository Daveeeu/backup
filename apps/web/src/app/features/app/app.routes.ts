import { Routes } from '@angular/router';

export const APP_ROUTES: Routes = [
  {
    path: '',
    pathMatch: 'full',
    redirectTo: 'dashboard',
  },
  {
    path: 'dashboard',
    title: 'Dashboard | Backup Platform Console',
    loadComponent: () =>
      import('./dashboard/dashboard.page').then(
        (module) => module.DashboardPageComponent,
      ),
  },
];
