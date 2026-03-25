import { Component, input } from '@angular/core';
import { UiSpinnerComponent } from '../spinner/ui-spinner.component';

@Component({
  selector: 'app-ui-button',
  standalone: true,
  imports: [UiSpinnerComponent],
  host: {
    '[style.width]': `fullWidth() ? '100%' : null`,
  },
  template: `
    <button
      class="ui-button"
      [class.secondary]="variant() === 'secondary'"
      [class.ghost]="variant() === 'ghost'"
      [class.full]="fullWidth()"
      [class.danger]="variant() === 'danger'"
      [class.large]="size() === 'lg'"
      [attr.type]="type()"
      [disabled]="disabled() || loading()"
    >
      @if (loading()) {
        <app-ui-spinner size="sm" />
      }

      <span class="content">
        <ng-content />
      </span>
    </button>
  `,
  styleUrl: './ui-button.component.scss',
})
export class UiButtonComponent {
  readonly type = input<'button' | 'submit'>('button');
  readonly variant = input<'primary' | 'secondary' | 'ghost' | 'danger'>(
    'primary',
  );
  readonly size = input<'md' | 'lg'>('md');
  readonly fullWidth = input(false);
  readonly loading = input(false);
  readonly disabled = input(false);
}
