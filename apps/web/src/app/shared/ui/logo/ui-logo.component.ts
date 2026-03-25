import { Component, input } from '@angular/core';
import { runtimeConfig } from '../../../core/config/runtime-config';

@Component({
  selector: 'app-ui-logo',
  standalone: true,
  template: `
    <div class="logo" [class.compact]="compact()">
      <span class="mark">{{ mark() }}</span>

      <div class="copy">
        <p class="eyebrow">{{ eyebrow() }}</p>
        <p class="title">{{ title() }}</p>
      </div>
    </div>
  `,
  styleUrl: './ui-logo.component.scss',
})
export class UiLogoComponent {
  readonly compact = input(false);
  readonly mark = input('BP');
  readonly eyebrow = input('Backup SaaS');
  readonly title = input(runtimeConfig.appName);
}
