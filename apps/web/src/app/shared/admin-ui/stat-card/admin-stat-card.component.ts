import { Component, input } from '@angular/core';

@Component({
  selector: 'app-admin-stat-card',
  standalone: true,
  template: `
    <section
      class="admin-stat-card"
      [class.warning]="tone() === 'warning'"
      [class.danger]="tone() === 'danger'"
      [class.success]="tone() === 'success'"
      [class.info]="tone() === 'info'"
    >
      <p class="admin-stat-card__label">{{ label() }}</p>
      <div class="admin-stat-card__value-row">
        <strong>{{ value() }}</strong>
        <ng-content select="[stat-trailing]" />
      </div>
      @if (detail()) {
        <p class="admin-stat-card__detail">{{ detail() }}</p>
      }
    </section>
  `,
  styleUrl: './admin-stat-card.component.scss',
})
export class AdminStatCardComponent {
  readonly label = input.required<string>();
  readonly value = input.required<string>();
  readonly detail = input<string>('');
  readonly tone = input<'default' | 'info' | 'success' | 'warning' | 'danger'>('default');
}
