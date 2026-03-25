import { Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-status-badge',
  standalone: true,
  template: `
    <span
      class="status-badge"
      [class.accent]="tone() === 'accent'"
      [class.success]="tone() === 'success'"
      [class.warning]="tone() === 'warning'"
      [class.danger]="tone() === 'danger'"
      [class.sm]="size() === 'sm'"
    >
      {{ label() }}
    </span>
  `,
  styleUrl: './ui-status-badge.component.scss',
})
export class UiStatusBadgeComponent {
  readonly label = input.required<string>();
  readonly tone = input<'neutral' | 'accent' | 'success' | 'warning' | 'danger'>(
    'neutral',
  );
  readonly size = input<'sm' | 'md'>('md');
}
