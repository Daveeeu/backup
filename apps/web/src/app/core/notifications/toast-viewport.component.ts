import { Component, inject } from '@angular/core';
import { NotificationService } from './notification.service';

@Component({
  selector: 'app-toast-viewport',
  standalone: true,
  template: `
    <div class="toast-viewport" aria-live="polite" aria-atomic="true">
      @for (notification of notifications.notifications(); track notification.id) {
        <article
          class="toast"
          [class.success]="notification.tone === 'success'"
          [class.warning]="notification.tone === 'warning'"
          [class.danger]="notification.tone === 'danger'"
        >
          <div class="toast-copy">
            <p class="toast-title">{{ notification.title }}</p>

            @if (notification.description) {
              <p class="toast-description">{{ notification.description }}</p>
            }
          </div>

          <button
            type="button"
            class="toast-close"
            aria-label="Dismiss notification"
            (click)="notifications.dismiss(notification.id)"
          >
            ×
          </button>
        </article>
      }
    </div>
  `,
  styleUrl: './toast-viewport.component.scss',
})
export class ToastViewportComponent {
  protected readonly notifications = inject(NotificationService);
}
