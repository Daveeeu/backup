import { Routes } from '@angular/router';

export const AUTH_ROUTES: Routes = [
  {
    path: '',
    loadComponent: () =>
      import('./auth-layout.component').then(
        (module) => module.AuthLayoutComponent,
      ),
    children: [
      {
        path: '',
        pathMatch: 'full',
        redirectTo: 'login',
      },
      {
        path: 'login',
        title: 'Sign In | Backup Platform Console',
        loadComponent: () =>
          import('./login/login.page').then(
            (module) => module.LoginPageComponent,
          ),
      },
      {
        path: 'register',
        title: 'Create Workspace | Backup Platform Console',
        loadComponent: () =>
          import('./register/register.page').then(
            (module) => module.RegisterPageComponent,
          ),
      },
    ],
  },
];
