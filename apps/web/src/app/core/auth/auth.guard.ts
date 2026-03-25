import { CanActivateChildFn, CanMatchFn, Router } from '@angular/router';
import { inject } from '@angular/core';
import { AuthSessionService } from './auth-session.service';

function createLoginRedirect(redirect?: string) {
  const router = inject(Router);

  return router.createUrlTree(['/auth/login'], {
    queryParams: redirect === '/app' ? undefined : { redirect },
  });
}

export const authGuard: CanMatchFn = (_route, segments) => {
  const session = inject(AuthSessionService);
  const redirect = `/${segments.map((segment) => segment.path).join('/')}`;

  return session.isAuthenticated() ? true : createLoginRedirect(redirect);
};

export const authChildGuard: CanActivateChildFn = (_route, state) => {
  const session = inject(AuthSessionService);

  return session.isAuthenticated() ? true : createLoginRedirect(state.url);
};
