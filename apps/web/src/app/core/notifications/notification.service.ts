import { Injectable, signal } from '@angular/core';

export type NotificationTone = 'info' | 'success' | 'warning' | 'danger';

export interface NotificationToast {
  id: number;
  title: string;
  description?: string;
  tone: NotificationTone;
  duration: number;
}

@Injectable({
  providedIn: 'root',
})
export class NotificationService {
  private readonly sequence = signal(0);
  private readonly notificationState = signal<NotificationToast[]>([]);

  readonly notifications = this.notificationState.asReadonly();

  info(title: string, description?: string, duration = 4500): void {
    this.push({ title, description, tone: 'info', duration });
  }

  success(title: string, description?: string, duration = 4200): void {
    this.push({ title, description, tone: 'success', duration });
  }

  warning(title: string, description?: string, duration = 4800): void {
    this.push({ title, description, tone: 'warning', duration });
  }

  danger(title: string, description?: string, duration = 5200): void {
    this.push({ title, description, tone: 'danger', duration });
  }

  dismiss(id: number): void {
    this.notificationState.update((notifications) =>
      notifications.filter((notification) => notification.id !== id),
    );
  }

  private push(
    notification: Omit<NotificationToast, 'id'>,
  ): void {
    const id = this.sequence() + 1;
    this.sequence.set(id);

    this.notificationState.update((notifications) => [
      ...notifications,
      {
        id,
        ...notification,
      },
    ]);

    globalThis.setTimeout(() => this.dismiss(id), notification.duration);
  }
}
