import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthSessionService } from '../auth/auth-session.service';
import { PlatformScope } from '../auth/auth.models';
import { UiButtonComponent } from '../../shared/ui/button/ui-button.component';
import { UiLogoComponent } from '../../shared/ui/logo/ui-logo.component';
import { UiPanelComponent } from '../../shared/ui/panel/ui-panel.component';

type AdminNavLink = {
  label: string;
  route: string;
  summary: string;
  badge: string;
  scopes: PlatformScope[];
};

@Component({
  selector: 'app-admin-shell',
  standalone: true,
  imports: [
    RouterLink,
    RouterLinkActive,
    RouterOutlet,
    UiButtonComponent,
    UiLogoComponent,
    UiPanelComponent,
  ],
  templateUrl: './admin-shell.component.html',
  styleUrl: './admin-shell.component.scss',
})
export class AdminShellComponent {
  private readonly auth = inject(AuthSessionService);

  protected readonly sidebarOpen = signal(false);
  protected readonly userMenuOpen = signal(false);
  protected readonly navLinks: AdminNavLink[] = [
    {
      label: 'Overview',
      route: '/admin/managed-storage/overview',
      summary: 'Workspace adoption, quota pressure and plan posture across the platform tier.',
      badge: 'Ops',
      scopes: ['managed_storage.read'],
    },
    {
      label: 'Compliance',
      route: '/admin/managed-storage/compliance',
      summary: 'Legal package acceptance coverage, document versions and internal audit trace.',
      badge: 'Legal',
      scopes: ['managed_storage.compliance'],
    },
    {
      label: 'Retention',
      route: '/admin/managed-storage/retention',
      summary: 'Expiry pressure, purge queue state and deletion attention for managed artifacts.',
      badge: 'Lifecycle',
      scopes: ['managed_storage.ops'],
    },
  ];

  protected readonly user = this.auth.user;
  protected readonly platformAccess = this.auth.platformAccess;
  protected readonly visibleNavLinks = computed(() =>
    this.navLinks.filter((link) => this.auth.hasAnyPlatformScope(link.scopes)),
  );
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

  protected async logout(): Promise<void> {
    this.userMenuOpen.set(false);
    await this.auth.logout();
  }
}
