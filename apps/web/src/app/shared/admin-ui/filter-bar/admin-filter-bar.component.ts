import { Component } from '@angular/core';

@Component({
  selector: 'app-admin-filter-bar',
  standalone: true,
  template: `
    <div class="admin-filter-bar">
      <ng-content />
    </div>
  `,
  styleUrl: './admin-filter-bar.component.scss',
})
export class AdminFilterBarComponent {}
