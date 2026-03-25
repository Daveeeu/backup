import { Component, input } from '@angular/core';

@Component({
  selector: 'app-ui-panel',
  standalone: true,
  template: `
    <section
      class="ui-panel"
      [class.soft]="variant() === 'soft'"
      [class.strong]="variant() === 'strong'"
      [class.tight]="padding() === 'sm'"
      [class.spacious]="padding() === 'lg'"
    >
      <ng-content />
    </section>
  `,
  styleUrl: './ui-panel.component.scss',
})
export class UiPanelComponent {
  readonly variant = input<'default' | 'soft' | 'strong'>('default');
  readonly padding = input<'sm' | 'md' | 'lg'>('md');
}
