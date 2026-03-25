import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiLogoComponent } from '../../../shared/ui/logo/ui-logo.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';

@Component({
  selector: 'app-landing-page',
  standalone: true,
  imports: [RouterLink, UiLogoComponent, UiPanelComponent],
  templateUrl: './landing.page.html',
  styleUrl: './landing.page.scss',
})
export class LandingPageComponent {
  protected readonly pillars = [
    {
      title: 'Outbound agent connectivity',
      body: 'Agents dial out from Linux servers and Docker hosts, so customer infrastructure keeps inbound ports closed.',
    },
    {
      title: 'Workspace-scoped operations',
      body: 'Every operator action stays anchored to a tenant workspace context, ready for future RBAC and usage limits.',
    },
    {
      title: 'Restore-first posture',
      body: 'Track retention, restore targets, approvals, and execution history from one calm, premium dashboard surface.',
    },
  ];

  protected readonly featureMatrix = [
    'Laravel 11 API-first backend',
    'Angular standalone operator console',
    'Go agent foundation for outbound sessions',
    'PostgreSQL, Redis, and S3-compatible storage',
  ];
}
