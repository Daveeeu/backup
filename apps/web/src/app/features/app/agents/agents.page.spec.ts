import { provideHttpClient } from '@angular/common/http';
import { convertToParamMap } from '@angular/router';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import { AgentsPageComponent } from './agents.page';

describe('AgentsPageComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AgentsPageComponent],
      providers: [
        provideHttpClient(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: {
            paramMap: of(convertToParamMap({})),
          },
        },
        {
          provide: AuthSessionService,
          useValue: {
            currentWorkspace: signal({
              role: 'operator',
              workspace: {
                id: '1',
                name: 'Demo workspace',
                slug: 'demo-workspace',
                settings: null,
                created_at: '2026-03-27T09:00:00Z',
                updated_at: '2026-03-27T09:00:00Z',
              },
            }).asReadonly(),
          },
        },
        {
          provide: WorkspaceResourcesApiService,
          useValue: {
            listAgents: () =>
              of({
                success: true,
                message: 'ok',
                data: {
                  agents: [
                    {
                      id: 'agent-01',
                      internal_id: 1,
                      name: 'Primary agent',
                      status: 'active',
                      hostname: 'agent.internal',
                      platform: 'linux/amd64',
                      version: '0.3.0',
                      last_seen_at: '2026-03-27T09:10:00Z',
                    },
                  ],
                },
              }),
            getAgent: () =>
              of({
                success: true,
                message: 'ok',
                data: {
                  agent: {
                    id: 'agent-01',
                    internal_id: 1,
                    name: 'Primary agent',
                    status: 'active',
                    fingerprint: 'sha256:test',
                    hostname: 'agent.internal',
                    platform: 'linux/amd64',
                    version: '0.3.0',
                    last_seen_at: '2026-03-27T09:10:00Z',
                    registered_at: '2026-03-27T09:00:00Z',
                    labels: {},
                    identity: {
                      id: 'cred-01',
                      key_algorithm: 'ed25519',
                      fingerprint: 'sha256:test',
                      last_used_at: '2026-03-27T09:10:00Z',
                    },
                  },
                },
              }),
            listAgentCredentials: () =>
              of({
                success: true,
                message: 'ok',
                data: {
                  agent: {
                    id: 'agent-01',
                    internal_id: 1,
                    name: 'Primary agent',
                    status: 'active',
                    hostname: 'agent.internal',
                    platform: 'linux/amd64',
                    version: '0.3.0',
                    last_seen_at: '2026-03-27T09:10:00Z',
                  },
                  credentials: [
                    {
                      id: 'cred-01',
                      status: 'active',
                      is_currently_usable: true,
                      key_algorithm: 'ed25519',
                      fingerprint: 'sha256:test',
                      issued_via: 'registration',
                      rotated_from_credential_id: null,
                      replacement_credential_id: null,
                      issued_at: '2026-03-27T09:00:00Z',
                      last_used_at: '2026-03-27T09:10:00Z',
                      expires_at: null,
                      revoked_at: null,
                      revocation_reason: null,
                      created_at: '2026-03-27T09:00:00Z',
                      updated_at: '2026-03-27T09:00:00Z',
                    },
                  ],
                  policy: {
                    max_active_credentials: 2,
                    active_credential_count: 1,
                    can_issue_replacement: true,
                    pending_cutover: false,
                    latest_issued_credential_id: 'cred-01',
                  },
                },
              }),
            rotateAgentCredential: () => of(),
            revokeAgentCredential: () => of(),
          },
        },
        {
          provide: NotificationService,
          useValue: {
            success: () => undefined,
            danger: () => undefined,
            warning: () => undefined,
          },
        },
      ],
    }).compileComponents();
  });

  it('renders the agent credential headline', () => {
    const fixture = TestBed.createComponent(AgentsPageComponent);
    fixture.detectChanges();

    const compiled = fixture.nativeElement as HTMLElement;

    expect(compiled.querySelector('h2')?.textContent).toContain('Manage agent reconnect secrets');
    expect(compiled.textContent).toContain('Workspace role');
  });
});
