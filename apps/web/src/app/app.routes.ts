import { Routes } from '@angular/router';
import { DashboardPageComponent } from './features/dashboard/dashboard.page';

export const routes: Routes = [
  {
    path: '',
    component: DashboardPageComponent,
    title: 'Backup Platform Console',
  },
];
