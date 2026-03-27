import { Component, input } from '@angular/core';

@Component({
  selector: 'app-admin-empty-state',
  standalone: true,
  template: `
    <section class="admin-empty-state" [class.danger]="tone() === 'danger'">
      <div class="admin-empty-state__copy">
        @if (eyebrow()) {
          <p class="admin-empty-state__eyebrow">{{ eyebrow() }}</p>
        }
        <h3>{{ title() }}</h3>
        <p>{{ description() }}</p>
      </div>

      <div class="admin-empty-state__actions">
        <ng-content />
      </div>
    </section>
  `,
  styleUrl: './admin-empty-state.component.scss',
})
export class AdminEmptyStateComponent {
  readonly eyebrow = input<string>('');
  readonly title = input.required<string>();
  readonly description = input.required<string>();
  readonly tone = input<'default' | 'danger'>('default');
}
