import { Component, input } from '@angular/core';
import { UiPanelComponent } from '../../ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../ui/skeleton/ui-skeleton.component';
import { AdminEmptyStateComponent } from '../empty-state/admin-empty-state.component';

@Component({
  selector: 'app-admin-data-table',
  standalone: true,
  imports: [UiPanelComponent, UiSkeletonComponent, AdminEmptyStateComponent],
  template: `
    <app-ui-panel variant="default" padding="md">
      <div class="admin-data-table__header">
        <div class="admin-data-table__copy">
          @if (eyebrow()) {
            <p class="admin-data-table__eyebrow">{{ eyebrow() }}</p>
          }
          <h3>{{ title() }}</h3>
          @if (description()) {
            <p>{{ description() }}</p>
          }
        </div>

        <div class="admin-data-table__header-actions">
          <ng-content select="[table-actions]" />
        </div>
      </div>

      <div class="admin-data-table__toolbar">
        <ng-content select="[table-toolbar]" />
      </div>

      @if (loading()) {
        <div class="admin-data-table__skeleton">
          @for (row of [1, 2, 3, 4]; track row) {
            <div class="admin-data-table__skeleton-row">
              <app-ui-skeleton width="18%" />
              <app-ui-skeleton width="12%" />
              <app-ui-skeleton width="22%" />
              <app-ui-skeleton width="14%" />
              <app-ui-skeleton width="10%" />
            </div>
          }
        </div>
      } @else if (error()) {
        <app-admin-empty-state
          tone="danger"
          title="Unable to load data"
          [description]="error() || 'The requested data could not be loaded.'"
        >
          <ng-content select="[table-error-actions]" />
        </app-admin-empty-state>
      } @else if (empty()) {
        <app-admin-empty-state
          [eyebrow]="emptyEyebrow()"
          [title]="emptyTitle()"
          [description]="emptyDescription()"
        >
          <ng-content select="[table-empty-actions]" />
        </app-admin-empty-state>
      } @else {
        <div class="admin-data-table__content">
          <ng-content />
        </div>
      }
    </app-ui-panel>
  `,
  styleUrl: './admin-data-table.component.scss',
})
export class AdminDataTableComponent {
  readonly title = input.required<string>();
  readonly description = input<string>('');
  readonly eyebrow = input<string>('');
  readonly loading = input(false);
  readonly empty = input(false);
  readonly error = input<string | null>(null);
  readonly emptyEyebrow = input<string>('No data');
  readonly emptyTitle = input<string>('Nothing to show');
  readonly emptyDescription = input<string>('Create or import the first record to continue.');
}
