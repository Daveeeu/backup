import { Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-spinner',
  standalone: true,
  template: `<span
    class="spinner"
    [class.small]="size() === 'sm'"
    [class.large]="size() === 'lg'"
  ></span>`,
  styleUrl: './ui-spinner.component.scss',
})
export class UiSpinnerComponent {
  readonly size = input<'sm' | 'md' | 'lg'>('md');
}
