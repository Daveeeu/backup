import { CanActivateChildFn, CanMatchFn, Route, Router, UrlSegment } from '@angular/router';
import { inject } from '@angular/core';
import { AuthSessionService } from './auth-session.service';
import { PlatformScope } from './auth.models';

function adminRedirect() {
  const router = inject(Router);

  return router.createUrlTree(['/app/dashboard']);
}

function routeScopes(route: Pick<Route, 'data'>): PlatformScope[] {
  const scopes = route.data?.['platformScopes'];

  return Array.isArray(scopes) ? (scopes as PlatformScope[]) : ['managed_storage.read'];
}

export const platformAccessGuard: CanMatchFn = (_route: Route, _segments: UrlSegment[]) => {
  const session = inject(AuthSessionService);

  return session.hasPlatformScope('managed_storage.read') ? true : adminRedirect();
};

export const platformScopeChildGuard: CanActivateChildFn = (route) => {
  const session = inject(AuthSessionService);
  const scopes = routeScopes(route);

  return session.hasAnyPlatformScope(scopes) ? true : adminRedirect();
};
