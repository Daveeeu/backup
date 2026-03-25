import { HttpErrorResponse } from '@angular/common/http';
import { ApiErrorResponse } from './api.models';

export function getApiErrorMessage(
  error: unknown,
  fallback = 'Something went wrong. Please try again.',
): string {
  if (error instanceof HttpErrorResponse) {
    const apiError = error.error as Partial<ApiErrorResponse> | undefined;

    if (typeof apiError?.message === 'string' && apiError.message.trim().length > 0) {
      return apiError.message;
    }

    if (typeof error.message === 'string' && error.message.trim().length > 0) {
      return error.message;
    }
  }

  if (error instanceof Error && error.message.trim().length > 0) {
    return error.message;
  }

  return fallback;
}

export function getValidationErrors(error: unknown): Record<string, string[]> {
  if (!(error instanceof HttpErrorResponse)) {
    return {};
  }

  const apiError = error.error as Partial<ApiErrorResponse> | undefined;

  return apiError?.errors ?? {};
}
