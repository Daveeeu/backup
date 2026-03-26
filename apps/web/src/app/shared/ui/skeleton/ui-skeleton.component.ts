import { Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-skeleton',
  standalone: true,
  host: {
    class: 'ui-skeleton-host',
    '[style.width]': 'width()',
    '[style.height]': 'height()',
  },
  template: `
    <span
      class="ui-skeleton"
      [class.card]="shape() === 'card'"
      [class.chip]="shape() === 'chip'"
      [class.circle]="shape() === 'circle'"
    ></span>
  `,
  styleUrl: './ui-skeleton.component.scss',
})
export class UiSkeletonComponent {
  readonly shape = input<'line' | 'card' | 'chip' | 'circle'>('line');
  readonly width = input<string | null>(null);
  readonly height = input<string | null>(null);
}
