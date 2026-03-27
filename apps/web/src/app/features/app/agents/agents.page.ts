import { CommonModule } from '@angular/common';
import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { WorkspaceRole } from '../../../core/auth/auth.models';
import {
  getApiErrorCode,
  getApiErrorMessage,
  getValidationErrors,
} from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import {
  AgentCredentialItem,
  AgentCredentialPolicySummary,
  AgentCredentialStatus,
  AgentItem,
  AgentStatus,
} from '../../../core/resources/workspace-resources.models';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

type CredentialDialog =
  | {
      kind: 'rotate';
    }
  | {
      kind: 'revoke';
      credential: AgentCredentialItem;
    };

@Component({
  selector: 'app-agents-page',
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
  templateUrl: './agents.page.html',
  styleUrl: './agents.page.scss',
})
export class AgentsPageComponent implements OnInit {
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly loading = signal(true);
  protected readonly detailLoading = signal(false);
  protected readonly actionLoading = signal(false);
  protected readonly pageError = signal<string | null>(null);
  protected readonly detailError = signal<string | null>(null);
  protected readonly validationErrors = signal<Record<string, string[]>>({});
  protected readonly agents = signal<AgentItem[]>([]);
  protected readonly selectedAgent = signal<AgentItem | null>(null);
  protected readonly credentials = signal<AgentCredentialItem[]>([]);
  protected readonly credentialPolicy = signal<AgentCredentialPolicySummary | null>(null);
  protected readonly dialog = signal<CredentialDialog | null>(null);
  protected readonly revocationReason = signal('compromised');
  protected readonly revealedCredential = signal<{
    credential: AgentCredentialItem;
    plainTextSecret: string;
  } | null>(null);

  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly currentRole = computed<WorkspaceRole>(
    () => this.currentWorkspace()?.role ?? 'viewer',
  );
  protected readonly canManageCredentials = computed(
    () =>
      this.currentRole() === 'operator' ||
      this.currentRole() === 'admin' ||
      this.currentRole() === 'owner',
  );
  protected readonly selectedAgentId = computed(() => this.selectedAgent()?.id ?? null);
  protected readonly selectedCredentialHealth = computed(
    () => this.credentialPolicy()?.active_credential_count ?? 0,
  );
  protected readonly canRotate = computed(
    () =>
      !!this.selectedAgent() &&
      this.canManageCredentials() &&
      !!this.credentialPolicy()?.can_issue_replacement,
  );
  protected readonly latestCredentialId = computed(
    () => this.credentialPolicy()?.latest_issued_credential_id ?? null,
  );
  protected readonly pendingCutover = computed(
    () => this.credentialPolicy()?.pending_cutover ?? false,
  );

  async ngOnInit(): Promise<void> {
    this.route.paramMap.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((params) => {
      void this.syncSelection(params.get('agentPublicId'));
    });
  }

  protected async reload(): Promise<void> {
    await this.syncSelection(this.selectedAgentId());
  }

  protected async selectAgent(agentPublicId: string): Promise<void> {
    await this.router.navigate(['/app/agents', agentPublicId]);
  }

  protected openRotateDialog(): void {
    this.validationErrors.set({});
    this.dialog.set({ kind: 'rotate' });
  }

  protected openRevokeDialog(credential: AgentCredentialItem): void {
    this.validationErrors.set({});
    this.revocationReason.set(
      credential.status === 'superseded' ? 'rotation_cleanup' : 'compromised',
    );
    this.dialog.set({
      kind: 'revoke',
      credential,
    });
  }

  protected closeDialog(): void {
    this.dialog.set(null);
    this.validationErrors.set({});
  }

  protected dismissReveal(): void {
    this.revealedCredential.set(null);
  }

  protected async confirmDialog(): Promise<void> {
    const dialog = this.dialog();
    const agentId = this.selectedAgentId();

    if (!dialog || !agentId) {
      return;
    }

    this.actionLoading.set(true);
    this.validationErrors.set({});

    try {
      if (dialog.kind === 'rotate') {
        const response = await firstValueFrom(this.api.rotateAgentCredential(agentId));

        this.revealedCredential.set({
          credential: response.data.credential,
          plainTextSecret: response.data.plain_text_secret,
        });

        this.notifications.success(
          'Replacement credential issued',
          'Copy the credential now and update the agent state before the next forced cutover.',
        );
      } else {
        const response = await firstValueFrom(
          this.api.revokeAgentCredential(agentId, dialog.credential.id, this.revocationReason()),
        );

        this.notifications.success(
          'Credential revoked',
          `${response.data.credential.id} can no longer be used by the agent.`,
        );
      }

      this.closeDialog();
      await this.loadAgentDetail(agentId);
    } catch (error) {
      this.validationErrors.set(getValidationErrors(error));

      const code = getApiErrorCode(error);
      const fallback =
        code === 'agent_active_credential_limit_reached'
          ? 'Finish the current cutover or revoke an active credential before issuing another one.'
          : 'The credential operation could not be completed right now.';

      this.notifications.danger('Credential action failed', getApiErrorMessage(error, fallback));
    } finally {
      this.actionLoading.set(false);
    }
  }

  protected async copyRevealedSecret(): Promise<void> {
    const revealed = this.revealedCredential();

    if (!revealed) {
      return;
    }

    if (!navigator?.clipboard?.writeText) {
      this.notifications.warning(
        'Clipboard unavailable',
        'Copy the replacement credential manually from the reveal panel.',
      );
      return;
    }

    await navigator.clipboard.writeText(revealed.plainTextSecret);

    this.notifications.success(
      'Credential copied',
      'Move it into the agent state or a secure secret manager before leaving this page.',
    );
  }

  protected formatDate(value: string | null | undefined): string {
    if (!value) {
      return 'Not recorded';
    }

    return new Intl.DateTimeFormat('en-US', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(value));
  }

  protected activeCountLabel(): string {
    const policy = this.credentialPolicy();

    if (!policy) {
      return 'No credential policy loaded';
    }

    return `${policy.active_credential_count} / ${policy.max_active_credentials} active`;
  }

  protected credentialTone(
    status: AgentCredentialStatus,
  ): 'neutral' | 'accent' | 'success' | 'warning' | 'danger' {
    switch (status) {
      case 'active':
        return 'success';
      case 'superseded':
        return 'warning';
      case 'expired':
      case 'revoked':
        return 'danger';
      default:
        return 'neutral';
    }
  }

  protected credentialStatusLabel(status: AgentCredentialStatus): string {
    switch (status) {
      case 'active':
        return 'Active';
      case 'superseded':
        return 'Superseded';
      case 'revoked':
        return 'Revoked';
      case 'expired':
        return 'Expired';
    }
  }

  protected agentTone(status: AgentStatus): 'success' | 'warning' | 'danger' {
    switch (status) {
      case 'active':
        return 'success';
      case 'offline':
      case 'pending':
        return 'warning';
      case 'revoked':
        return 'danger';
    }
  }

  protected revocationSummary(credential: AgentCredentialItem): string {
    if (credential.status === 'superseded' && credential.is_currently_usable) {
      return 'A newer credential exists. This one can still authenticate until the cutover completes.';
    }

    if (credential.revocation_reason) {
      return `Revocation reason: ${credential.revocation_reason.replace(/_/g, ' ')}.`;
    }

    if (!credential.is_currently_usable) {
      return 'This credential can no longer authenticate the agent.';
    }

    return 'This credential is still valid for agent authentication.';
  }

  protected revokeWarning(credential: AgentCredentialItem): string {
    const lastUsableCredential =
      this.credentials().filter((item) => item.is_currently_usable).length <= 1 &&
      credential.is_currently_usable;

    if (lastUsableCredential) {
      return 'This is the last usable credential. Revoking it cuts the agent off until a new credential is installed or the agent is re-registered.';
    }

    return 'Revoking this credential blocks only the selected secret. Other active credentials can still reconnect.';
  }

  protected issuedViaLabel(issuedVia: string): string {
    switch (issuedVia) {
      case 'registration':
        return 'Registration';
      case 'agent_rotation':
        return 'Agent self-rotation';
      case 'operator_rotation':
        return 'Operator rotation';
      default:
        return issuedVia.replace(/_/g, ' ');
    }
  }

  private async syncSelection(routeAgentId: string | null): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const agentsResponse = await firstValueFrom(this.api.listAgents());
      const agents = agentsResponse.data.agents;

      this.agents.set(agents);

      const fallbackAgentId =
        routeAgentId && agents.some((agent) => agent.id === routeAgentId)
          ? routeAgentId
          : (agents[0]?.id ?? null);

      if (!fallbackAgentId) {
        this.selectedAgent.set(null);
        this.credentials.set([]);
        this.credentialPolicy.set(null);
        return;
      }

      await this.loadAgentDetail(fallbackAgentId);
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(error, 'The agents workspace view could not be loaded.'),
      );
    } finally {
      this.loading.set(false);
    }
  }

  private async loadAgentDetail(agentPublicId: string): Promise<void> {
    this.detailLoading.set(true);
    this.detailError.set(null);

    try {
      const agentResponse = await firstValueFrom(this.api.getAgent(agentPublicId));
      this.selectedAgent.set(agentResponse.data.agent);

      if (this.canManageCredentials()) {
        const credentialResponse = await firstValueFrom(
          this.api.listAgentCredentials(agentPublicId),
        );
        this.credentials.set(credentialResponse.data.credentials);
        this.credentialPolicy.set(credentialResponse.data.policy);
      } else {
        this.credentials.set([]);
        this.credentialPolicy.set(null);
      }
    } catch (error) {
      this.detailError.set(
        getApiErrorMessage(error, 'The selected agent details could not be loaded.'),
      );
    } finally {
      this.detailLoading.set(false);
    }
  }
}
