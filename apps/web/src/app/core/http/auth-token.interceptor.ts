import { HttpErrorResponse, HttpInterceptorFn, HttpXsrfTokenExtractor } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { AuthSessionService } from '../auth/auth-session.service';
import { isBackendRequestUrl } from './backend-url.utils';

const mutatingMethods = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);

export const authTokenInterceptor: HttpInterceptorFn = (request, next) => {
  const session = inject(AuthSessionService);
  const xsrfTokenExtractor = inject(HttpXsrfTokenExtractor);
  const isBackendRequest = isBackendRequestUrl(request.url);
  const shouldAttachXsrf = isBackendRequest && mutatingMethods.has(request.method.toUpperCase());

  let authenticatedRequest = isBackendRequest
    ? request.clone({
        withCredentials: true,
        setHeaders: {
          'X-Requested-With': 'XMLHttpRequest',
        },
      })
    : request;

  const xsrfToken = shouldAttachXsrf ? xsrfTokenExtractor.getToken() : null;

  if (xsrfToken && !authenticatedRequest.headers.has('X-XSRF-TOKEN')) {
    authenticatedRequest = authenticatedRequest.clone({
      setHeaders: {
        'X-XSRF-TOKEN': xsrfToken,
      },
    });
  }

  return next(authenticatedRequest).pipe(
    catchError((error) => {
      if (
        error instanceof HttpErrorResponse &&
        error.status === 401 &&
        isBackendRequest &&
        session.isAuthenticated()
      ) {
        void session.handleUnauthorized();
      }

      return throwError(() => error);
    }),
  );
};
