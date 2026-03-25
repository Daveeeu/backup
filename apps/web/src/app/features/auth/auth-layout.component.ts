import { Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { UiLogoComponent } from '../../shared/ui/logo/ui-logo.component';
import { UiPanelComponent } from '../../shared/ui/panel/ui-panel.component';

@Component({
  selector: 'app-auth-layout',
  standalone: true,
  imports: [RouterLink, RouterOutlet, UiLogoComponent, UiPanelComponent],
  templateUrl: './auth-layout.component.html',
  styleUrl: './auth-layout.component.scss',
})
export class AuthLayoutComponent {
  protected readonly highlights = [
    'Outbound-only agents keep customer firewalls closed.',
    'Workspace-scoped access keeps every restore path tenant-safe.',
    'Laravel API and Angular console stay aligned around a clean JSON contract.',
  ];
}
