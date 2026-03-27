import { provideHttpClient } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { WorkspaceApiTokenService } from '../../../core/auth/workspace-api-token.service';
import { NotificationService } from '../../../core/notifications/notification.service';
import { ApiTokensPageComponent } from './api-tokens.page';

describe('ApiTokensPageComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ApiTokensPageComponent],
      providers: [
        provideHttpClient(),
        provideRouter([]),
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
          provide: WorkspaceApiTokenService,
          useValue: {
            loading: signal(false).asReadonly(),
            saving: signal(false).asReadonly(),
            error: signal(null).asReadonly(),
            tokens: signal([]).asReadonly(),
            availableScopes: signal([
              {
                value: 'workspace.read',
                label: 'Workspace read',
                description: 'Read workspace-scoped state.',
                recommended: true,
              },
            ]).asReadonly(),
            createdToken: signal(null).asReadonly(),
            refresh: async () => undefined,
            create: async () => undefined,
            revoke: async () => undefined,
            clearCreatedToken: () => undefined,
            isRevoking: () => false,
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

  it('renders the machine access headline', () => {
    const fixture = TestBed.createComponent(ApiTokensPageComponent);
    fixture.detectChanges();

    const compiled = fixture.nativeElement as HTMLElement;

    expect(compiled.querySelector('h2')?.textContent).toContain('Workspace-bound API tokens');
    expect(compiled.textContent).toContain('Sanctum cookie session');
  });
});
