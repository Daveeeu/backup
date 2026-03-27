import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import {
  ActivatedRouteSnapshot,
  NavigationEnd,
  Router,
  RouterLink,
  RouterLinkActive,
  RouterOutlet,
} from '@angular/router';
import { filter, map, startWith } from 'rxjs';
import { AuthSessionService } from '../auth/auth-session.service';
import { NotificationService } from '../notifications/notification.service';
import { UiButtonComponent } from '../../shared/ui/button/ui-button.component';
import { UiLogoComponent } from '../../shared/ui/logo/ui-logo.component';
import { UiStatusBadgeComponent } from '../../shared/ui/status-badge/ui-status-badge.component';
import { UiSpinnerComponent } from '../../shared/ui/spinner/ui-spinner.component';

type NavItem = {
  label: string;
  route: string;
  badge?: string;
};

type NavGroup = {
  label: string;
  items: NavItem[];
};

type Breadcrumb = {
  label: string;
  route?: string;
};

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [
    CommonModule,
    RouterLink,
    RouterLinkActive,
    RouterOutlet,
    UiButtonComponent,
    UiLogoComponent,
    UiStatusBadgeComponent,
    UiSpinnerComponent,
  ],
  templateUrl: './app-shell.component.html',
  styleUrl: './app-shell.component.scss',
})
export class AppShellComponent {
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly router = inject(Router);

  private readonly routeSnapshot = toSignal(
    this.router.events.pipe(
      filter((event): event is NavigationEnd => event instanceof NavigationEnd),
      startWith(null),
      map(() => this.router.routerState.snapshot.root),
    ),
  );

  protected readonly sidebarOpen = signal(false);
  protected readonly userMenuOpen = signal(false);
  protected readonly navGroups: NavGroup[] = [
    {
      label: 'Overview',
      items: [
        {
          label: 'Dashboard',
          route: '/app/dashboard',
        },
      ],
    },
    {
      label: 'Infrastructure',
      items: [
        {
          label: 'Agents',
          route: '/app/agents',
        },
        {
          label: 'Databases',
          route: '/app/database-connections',
        },
        {
          label: 'Storage targets',
          route: '/app/storage-targets',
        },
      ],
    },
    {
      label: 'Backups',
      items: [
        {
          label: 'Policies',
          route: '/app/backup-policies',
        },
        {
          label: 'Artifacts',
          route: '/app/backup-artifacts',
        },
      ],
    },
    {
      label: 'Restores',
      items: [
        {
          label: 'Restore history',
          route: '/app/restore-history',
        },
      ],
    },
    {
      label: 'Storage',
      items: [
        {
          label: 'Managed storage',
          route: '/app/managed-storage',
          badge: 'Plan',
        },
      ],
    },
    {
      label: 'Subscription',
      items: [
        {
          label: 'Usage and limits',
          route: '/app/dashboard',
          badge: 'Summary',
        },
      ],
    },
    {
      label: 'Compliance',
      items: [
        {
          label: 'Legal and consent',
          route: '/app/compliance',
        },
      ],
    },
    {
      label: 'Settings',
      items: [
        {
          label: 'API tokens',
          route: '/app/api-tokens',
        },
      ],
    },
  ];

  protected readonly user = this.auth.user;
  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly memberships = computed(() =>
    this.auth.memberships().filter((membership) => membership.workspace !== undefined),
  );
  protected readonly workspaceSwitching = this.auth.workspaceSwitching;
  protected readonly internalConsoleAvailable = computed(() =>
    this.auth.hasPlatformScope('managed_storage.read'),
  );
  protected readonly breadcrumbs = computed(() => this.buildBreadcrumbs(this.routeSnapshot()));
  protected readonly currentPageTitle = computed(
    () => this.breadcrumbs()[this.breadcrumbs().length - 1]?.label ?? 'Dashboard',
  );
  protected readonly currentPageSection = computed(
    () => this.breadcrumbs()[0]?.label ?? 'Overview',
  );
  protected readonly currentPlan = computed(
    () => this.currentWorkspace()?.workspace.subscription?.plan?.name ?? 'Free',
  );
  protected readonly currentSubscriptionStatus = computed(() => {
    const status = this.currentWorkspace()?.workspace.subscription?.status;

    if (!status) {
      return 'active';
    }

    return status.replaceAll('_', ' ');
  });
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
        `${workspace.workspace.name} is now the active admin context.`,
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

  private buildBreadcrumbs(snapshot: ActivatedRouteSnapshot | undefined | null): Breadcrumb[] {
    if (!snapshot) {
      return [];
    }

    const breadcrumbs: Breadcrumb[] = [];
    const pathSegments: string[] = [];
    let node: ActivatedRouteSnapshot | null = snapshot;

    while (node) {
      const routeConfigPath = node.routeConfig?.path ?? '';

      if (routeConfigPath && !routeConfigPath.startsWith(':')) {
        pathSegments.push(...routeConfigPath.split('/'));
      }

      const title = this.labelFromRoute(node);

      if (title) {
        const route = pathSegments.length > 0 ? `/${pathSegments.join('/')}` : undefined;
        breadcrumbs.push({
          label: title,
          route,
        });
      }

      node = node.firstChild ?? null;
    }

    return breadcrumbs.length > 0 ? breadcrumbs : [{ label: 'Dashboard', route: '/app/dashboard' }];
  }

  private labelFromRoute(snapshot: ActivatedRouteSnapshot): string | null {
    const routeTitle = snapshot.title;

    if (typeof routeTitle === 'string' && routeTitle.trim() !== '') {
      return routeTitle.replace(/\s+\|\s+Backup Platform Console$/, '').trim();
    }

    const rawPath = snapshot.routeConfig?.path;

    if (!rawPath || rawPath.startsWith(':')) {
      return null;
    }

    return rawPath
      .split('/')
      .map((segment) => segment.replace(/-/g, ' '))
      .map((segment) => segment.charAt(0).toUpperCase() + segment.slice(1))
      .join(' ');
  }
}
