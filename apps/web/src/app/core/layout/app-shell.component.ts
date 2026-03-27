import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthSessionService } from '../auth/auth-session.service';
import { NotificationService } from '../notifications/notification.service';
import { UiButtonComponent } from '../../shared/ui/button/ui-button.component';
import { UiLogoComponent } from '../../shared/ui/logo/ui-logo.component';
import { UiPanelComponent } from '../../shared/ui/panel/ui-panel.component';
import { UiSpinnerComponent } from '../../shared/ui/spinner/ui-spinner.component';

type NavLink = {
  label: string;
  route: string;
  summary: string;
  badge?: string;
};

type ComingSoonItem = {
  label: string;
  summary: string;
};

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [
    RouterLink,
    RouterLinkActive,
    RouterOutlet,
    UiButtonComponent,
    UiLogoComponent,
    UiPanelComponent,
    UiSpinnerComponent,
  ],
  templateUrl: './app-shell.component.html',
  styleUrl: './app-shell.component.scss',
})
export class AppShellComponent {
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);

  protected readonly sidebarOpen = signal(false);
  protected readonly userMenuOpen = signal(false);
  protected readonly navLinks: NavLink[] = [
    {
      label: 'Dashboard',
      route: '/app/dashboard',
      badge: 'Live',
      summary: 'Platform posture, active workspace, onboarding next steps',
    },
    {
      label: 'Managed storage',
      route: '/app/managed-storage',
      badge: 'Featured',
      summary: 'Plan comparison, legal posture, quota usage and default mode controls',
    },
    {
      label: 'Compliance',
      route: '/app/compliance',
      badge: 'Review',
      summary: 'Versioned legal documents, workspace consent status and acceptance audit trail',
    },
    {
      label: 'API tokens',
      route: '/app/api-tokens',
      badge: 'Scoped',
      summary: 'Workspace-bound machine credentials for CLI, CI and external integrations',
    },
    {
      label: 'Agents',
      route: '/app/agents',
      badge: 'Secure',
      summary: 'Heartbeat posture, credential lifecycle and incident-ready agent access controls',
    },
    {
      label: 'Storage targets',
      route: '/app/storage-targets',
      badge: 'Ready',
      summary: 'User-owned S3 and MinIO destinations for backup artifacts',
    },
    {
      label: 'Database connections',
      route: '/app/database-connections',
      badge: 'Ready',
      summary: 'Workspace-scoped PostgreSQL and MySQL source definitions',
    },
    {
      label: 'Backup policies',
      route: '/app/backup-policies',
      badge: 'New',
      summary: 'Agent-bound schedules, manual dispatch and job history',
    },
    {
      label: 'Backup artifacts',
      route: '/app/backup-artifacts',
      badge: 'Safe',
      summary: 'Snapshot inventory with restore requests gated behind approvals',
    },
    {
      label: 'Restore history',
      route: '/app/restore-history',
      badge: 'Guarded',
      summary: 'Approval queue, execution states and safety-focused restore audit trail',
    },
  ];
  protected readonly upcoming: ComingSoonItem[] = [
    {
      label: 'Audit trail',
      summary: 'Operator actions, restore approvals, and tenant-wide investigation views',
    },
  ];

  protected readonly user = this.auth.user;
  protected readonly internalConsoleAvailable = computed(() =>
    this.auth.hasPlatformScope('managed_storage.read'),
  );
  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly memberships = computed(() =>
    this.auth.memberships().filter((membership) => membership.workspace !== undefined),
  );
  protected readonly workspaceSwitching = this.auth.workspaceSwitching;
  protected readonly userInitials = computed(() => {
    const user = this.user();

    if (!user) {
      return 'BP';
    }

    return user.name
      .split(' ')
      .slice(0, 2)
      .map((part) => part[0]?.toUpperCase() ?? '')
      .join('');
  });

  protected closeSidebar(): void {
    this.sidebarOpen.set(false);
  }

  protected toggleSidebar(): void {
    this.sidebarOpen.update((open) => !open);
  }

  protected toggleUserMenu(): void {
    this.userMenuOpen.update((open) => !open);
  }

  protected closeUserMenu(): void {
    this.userMenuOpen.set(false);
  }

  protected async onWorkspaceChange(workspaceId: string): Promise<void> {
    if (!workspaceId) {
      return;
    }

    try {
      const workspace = await this.auth.setCurrentWorkspace(workspaceId);

      this.notifications.success(
        'Workspace switched',
        `${workspace.workspace.name} is now the active context.`,
      );
    } catch {
      this.notifications.danger(
        'Workspace switch failed',
        'The selected workspace context could not be activated.',
      );
    }
  }

  protected async logout(): Promise<void> {
    this.userMenuOpen.set(false);
    await this.auth.logout();
  }
}
