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
      import('./dashboard/dashboard.page').then((module) => module.DashboardPageComponent),
  },
  {
    path: 'compliance',
    title: 'Compliance | Backup Platform Console',
    loadComponent: () =>
      import('./compliance/compliance.page').then((module) => module.CompliancePageComponent),
  },
  {
    path: 'managed-storage',
    title: 'Managed Storage | Backup Platform Console',
    loadComponent: () =>
      import('./managed-storage/managed-storage.page').then(
        (module) => module.ManagedStoragePageComponent,
      ),
  },
  {
    path: 'api-tokens',
    title: 'API Tokens | Backup Platform Console',
    loadComponent: () =>
      import('./api-tokens/api-tokens.page').then((module) => module.ApiTokensPageComponent),
  },
  {
    path: 'agents',
    title: 'Agents | Backup Platform Console',
    loadComponent: () =>
      import('./agents/agents.page').then((module) => module.AgentsPageComponent),
  },
  {
    path: 'agents/:agentPublicId',
    title: 'Agent Details | Backup Platform Console',
    loadComponent: () =>
      import('./agents/agents.page').then((module) => module.AgentsPageComponent),
  },
  {
    path: 'storage-targets',
    title: 'Storage Targets | Backup Platform Console',
    loadComponent: () =>
      import('./storage-targets/storage-targets.page').then(
        (module) => module.StorageTargetsPageComponent,
      ),
  },
  {
    path: 'database-connections',
    title: 'Database Connections | Backup Platform Console',
    loadComponent: () =>
      import('./database-connections/database-connections.page').then(
        (module) => module.DatabaseConnectionsPageComponent,
      ),
  },
  {
    path: 'backup-policies',
    title: 'Backup Policies | Backup Platform Console',
    loadComponent: () =>
      import('./backup-policies/backup-policies.page').then(
        (module) => module.BackupPoliciesPageComponent,
      ),
  },
  {
    path: 'backup-artifacts',
    title: 'Backup Artifacts | Backup Platform Console',
    loadComponent: () =>
      import('./backup-artifacts/backup-artifacts.page').then(
        (module) => module.BackupArtifactsPageComponent,
      ),
  },
  {
    path: 'restore-history',
    title: 'Restore History | Backup Platform Console',
    loadComponent: () =>
      import('./restore-history/restore-history.page').then(
        (module) => module.RestoreHistoryPageComponent,
      ),
  },
];
