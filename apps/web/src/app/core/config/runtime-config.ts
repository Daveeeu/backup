export interface AppRuntimeConfig {
  appName: string;
  apiBaseUrl: string;
  agentRelayUrl: string;
}

declare global {
  interface Window {
    __APP_CONFIG__?: Partial<AppRuntimeConfig>;
  }
}

const defaults: AppRuntimeConfig = {
  appName: 'Backup Platform Console',
  apiBaseUrl: 'http://localhost:8000/api/v1',
  agentRelayUrl: 'ws://localhost:8000/ws/agent',
};

export const runtimeConfig: AppRuntimeConfig = {
  ...defaults,
  ...(typeof window === 'undefined' ? {} : window.__APP_CONFIG__),
};
