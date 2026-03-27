import { CommonModule } from '@angular/common';
import { Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';

export type AdminBreadcrumb = {
  label: string;
  route?: string;
};

@Component({
  selector: 'app-admin-page-header',
  standalone: true,
  imports: [CommonModule, RouterLink],
  template: `
    <header class="admin-page-header">
      <div class="admin-page-header__copy">
        @if (breadcrumbs().length > 0) {
          <nav class="admin-page-header__breadcrumbs" aria-label="Breadcrumb">
            @for (breadcrumb of breadcrumbs(); track breadcrumb.label; let last = $last) {
              @if (!last && breadcrumb.route) {
                <a [routerLink]="breadcrumb.route">{{ breadcrumb.label }}</a>
              } @else {
                <span>{{ breadcrumb.label }}</span>
              }
            }
          </nav>
        }

        @if (eyebrow()) {
          <p class="admin-page-header__eyebrow">{{ eyebrow() }}</p>
        }

        <div class="admin-page-header__title-row">
          <div>
            <h1>{{ title() }}</h1>

            @if (description()) {
              <p>{{ description() }}</p>
            }
          </div>

          <div class="admin-page-header__meta">
            <ng-content select="[header-meta]" />
          </div>
        </div>
      </div>

      <div class="admin-page-header__actions">
        <ng-content select="[header-actions]" />
      </div>
    </header>
  `,
  styleUrl: './admin-page-header.component.scss',
})
export class AdminPageHeaderComponent {
  readonly title = input.required<string>();
  readonly description = input<string>('');
  readonly eyebrow = input<string>('');
  readonly breadcrumbs = input<AdminBreadcrumb[]>([]);
}
