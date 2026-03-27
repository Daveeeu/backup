import { Routes } from '@angular/router';

export const ADMIN_ROUTES: Routes = [
  {
    path: '',
    pathMatch: 'full',
    redirectTo: 'managed-storage/overview',
  },
  {
    path: 'managed-storage/overview',
    title: 'Managed Storage Overview | Backup Platform Internal Console',
    data: {
      platformScopes: ['managed_storage.read'],
    },
    loadComponent: () =>
      import('./managed-storage-overview/managed-storage-overview.page').then(
        (module) => module.ManagedStorageOverviewPageComponent,
      ),
  },
  {
    path: 'managed-storage/compliance',
    title: 'Managed Storage Compliance | Backup Platform Internal Console',
    data: {
      platformScopes: ['managed_storage.compliance'],
    },
    loadComponent: () =>
      import('./managed-storage-compliance/managed-storage-compliance.page').then(
        (module) => module.ManagedStorageCompliancePageComponent,
      ),
  },
  {
    path: 'managed-storage/retention',
    title: 'Managed Storage Retention | Backup Platform Internal Console',
    data: {
      platformScopes: ['managed_storage.ops'],
    },
    loadComponent: () =>
      import('./managed-storage-retention/managed-storage-retention.page').then(
        (module) => module.ManagedStorageRetentionPageComponent,
      ),
  },
];
