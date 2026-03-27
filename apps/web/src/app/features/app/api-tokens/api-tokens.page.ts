import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import {
  MachineTokenAbility,
  MachineTokenScopeDefinition,
  WorkspaceApiToken,
} from '../../../core/auth/auth.models';
import { WorkspaceApiTokenService } from '../../../core/auth/workspace-api-token.service';
import { NotificationService } from '../../../core/notifications/notification.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

type AccessModelCard = {
  eyebrow: string;
  title: string;
  detail: string;
  points: string[];
  tone: 'neutral' | 'accent';
};

@Component({
  selector: 'app-api-tokens-page',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterLink,
    UiButtonComponent,
    UiPanelComponent,
    UiSkeletonComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './api-tokens.page.html',
  styleUrl: './api-tokens.page.scss',
})
export class ApiTokensPageComponent implements OnInit {
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly workspaceApiTokens = inject(WorkspaceApiTokenService);

  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly loading = this.workspaceApiTokens.loading;
  protected readonly saving = this.workspaceApiTokens.saving;
  protected readonly pageError = this.workspaceApiTokens.error;
  protected readonly tokens = this.workspaceApiTokens.tokens;
  protected readonly availableScopes = this.workspaceApiTokens.availableScopes;
  protected readonly createdToken = this.workspaceApiTokens.createdToken;

  protected readonly tokenName = signal('');
  protected readonly expiresInDays = signal(30);
  protected readonly selectedAbilities = signal<MachineTokenAbility[]>([]);
  protected readonly accessModelCards: AccessModelCard[] = [
    {
      eyebrow: 'Browser session',
      title: 'Sanctum cookie session for the Angular operator console',
      detail:
        'Browser sign-in stays on secure, httpOnly cookies with CSRF protection. The UI never needs a bearer token in local storage.',
      points: [
        'Cookie + CSRF protected',
        'Session refresh stays browser-only',
        'Recommended for daily operator work',
      ],
      tone: 'accent',
    },
    {
      eyebrow: 'Machine client',
      title: 'Workspace-bound bearer token for CLI and external integrations',
      detail:
        'Machine tokens are created explicitly from settings, scoped to one workspace, revokable and only visible once at issue time.',
      points: [
        'Bearer token for non-browser clients',
        'Scope-limited and revokable',
        'Recommended for automation and CI/CD hooks',
      ],
      tone: 'neutral',
    },
  ];

  protected readonly canSubmit = computed(
    () =>
      this.tokenName().trim().length >= 2 && this.selectedAbilities().length > 0 && !this.saving(),
  );
  protected readonly scopeHint = computed(() => {
    const scopes = this.availableScopes();

    if (scopes.length === 0) {
      return 'No workspace token scopes are available for the current role.';
    }

    if (scopes.every((scope) => scope.value === 'workspace.read')) {
      return 'The current workspace role can issue read-only machine tokens.';
    }

    return 'Write scopes are only granted to operator-level roles and above.';
  });

  async ngOnInit(): Promise<void> {
    await this.reload();
  }

  protected async reload(): Promise<void> {
    await this.workspaceApiTokens.refresh();
    this.syncRecommendedScopes();
  }

  protected scopeSelected(scope: MachineTokenScopeDefinition): boolean {
    return this.selectedAbilities().includes(scope.value);
  }

  protected toggleScope(scope: MachineTokenScopeDefinition, checked: boolean): void {
    this.selectedAbilities.update((selected) => {
      if (checked) {
        return [...selected, scope.value].filter(
          (value, index, values) => values.indexOf(value) === index,
        );
      }

      return selected.filter((value) => value !== scope.value);
    });
  }

  protected async issueToken(): Promise<void> {
    if (!this.canSubmit()) {
      this.notifications.warning(
        'Token form incomplete',
        'Choose at least one scope and a human-readable token name before issuing a machine token.',
      );
      return;
    }

    try {
      const created = await this.workspaceApiTokens.create({
        name: this.tokenName().trim(),
        abilities: this.selectedAbilities(),
        expires_in_days: this.expiresInDays(),
      });

      this.notifications.success(
        'Workspace API token created',
        `${created.token.name} is ready. Copy the secret now because it will not be shown again.`,
      );

      this.tokenName.set('');
      this.expiresInDays.set(30);
      this.syncRecommendedScopes();
    } catch {
      this.notifications.danger(
        'Token creation failed',
        this.pageError() ?? 'The workspace API token could not be created right now.',
      );
    }
  }

  protected async revokeToken(token: WorkspaceApiToken): Promise<void> {
    try {
      await this.workspaceApiTokens.revoke(token.id);

      this.notifications.success(
        'Workspace API token revoked',
        `${token.name} can no longer authenticate machine clients.`,
      );
    } catch {
      this.notifications.danger(
        'Token revoke failed',
        this.pageError() ?? 'The workspace API token could not be revoked right now.',
      );
    }
  }

  protected async copyCreatedToken(): Promise<void> {
    const created = this.createdToken();
    if (!created) {
      return;
    }

    if (!navigator?.clipboard?.writeText) {
      this.notifications.warning(
        'Clipboard unavailable',
        'Copy the machine token manually from the reveal panel.',
      );
      return;
    }

    await navigator.clipboard.writeText(created.plainTextToken);

    this.notifications.success(
      'Machine token copied',
      'Store it in a secure secret manager before closing this page.',
    );
  }

  protected dismissCreatedToken(): void {
    this.workspaceApiTokens.clearCreatedToken();
  }

  protected isRevoking(tokenId: string): boolean {
    return this.workspaceApiTokens.isRevoking(tokenId);
  }

  protected formatDate(value: string | null): string {
    if (!value) {
      return 'Not used yet';
    }

    return new Intl.DateTimeFormat('en-US', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(value));
  }

  protected tokenState(token: WorkspaceApiToken): {
    label: string;
    tone: 'neutral' | 'accent' | 'success' | 'warning' | 'danger';
  } {
    if (token.is_expired) {
      return {
        label: 'Expired',
        tone: 'danger',
      };
    }

    if (!token.last_used_at) {
      return {
        label: 'Unused',
        tone: 'warning',
      };
    }

    return {
      label: 'Active',
      tone: 'success',
    };
  }

  protected trackByTokenId(_: number, token: WorkspaceApiToken): string {
    return token.id;
  }

  private syncRecommendedScopes(): void {
    const scopes = this.availableScopes();
    const availableValues = scopes.map((scope) => scope.value);
    const selected = this.selectedAbilities().filter((ability) =>
      availableValues.includes(ability),
    );

    if (selected.length > 0) {
      this.selectedAbilities.set(selected);
      return;
    }

    const recommended = scopes.filter((scope) => scope.recommended).map((scope) => scope.value);

    this.selectedAbilities.set(recommended.length > 0 ? recommended : availableValues.slice(0, 1));
  }
}
