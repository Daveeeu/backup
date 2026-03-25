import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { getApiErrorMessage } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';

@Component({
  selector: 'app-login-page',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, UiButtonComponent, UiPanelComponent],
  templateUrl: './login.page.html',
  styleUrl: './login.page.scss',
})
export class LoginPageComponent {
  private readonly formBuilder = inject(FormBuilder);
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  protected readonly submitting = signal(false);
  protected readonly errorMessage = signal<string | null>(null);
  protected readonly form = this.formBuilder.nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required]],
  });

  protected async submit(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    this.submitting.set(true);
    this.errorMessage.set(null);

    try {
      await this.auth.login(this.form.getRawValue());

      this.notifications.success(
        'Signed in',
        'Your workspace console is ready.',
      );

      const redirect =
        this.route.snapshot.queryParamMap.get('redirect') ?? '/app/dashboard';

      await this.router.navigateByUrl(redirect);
    } catch (error) {
      this.errorMessage.set(
        getApiErrorMessage(
          error,
          'We could not sign you in with those credentials.',
        ),
      );
    } finally {
      this.submitting.set(false);
    }
  }

  protected fieldError(field: 'email' | 'password'): string | null {
    const control = this.form.controls[field];

    if (!control.touched && !control.dirty) {
      return null;
    }

    if (control.hasError('required')) {
      return 'This field is required.';
    }

    if (control.hasError('email')) {
      return 'Enter a valid email address.';
    }

    return null;
  }
}
