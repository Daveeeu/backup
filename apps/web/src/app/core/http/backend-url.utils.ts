import { runtimeConfig } from '../config/runtime-config';

function windowOrigin(): string {
  return typeof window === 'undefined' ? 'http://localhost' : window.location.origin;
}

export function resolveApiBaseUrl(): URL {
  return new URL(runtimeConfig.apiBaseUrl, windowOrigin());
}

export function resolveBackendUrl(path: string): string {
  return new URL(path, resolveApiBaseUrl().origin).toString();
}

export function isBackendRequestUrl(url: string): boolean {
  const requestUrl = new URL(url, windowOrigin());
  const apiBaseUrl = resolveApiBaseUrl();
  const apiPathPrefix = apiBaseUrl.pathname.replace(/\/$/, '');

  return (
    requestUrl.origin === apiBaseUrl.origin &&
    (requestUrl.pathname.startsWith(apiPathPrefix) || requestUrl.pathname.startsWith('/sanctum/'))
  );
}
