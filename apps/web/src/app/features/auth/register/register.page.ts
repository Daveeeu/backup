import {
  Component,
  computed,
  inject,
  signal,
} from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { startWith } from 'rxjs';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import {
  passwordMatchValidator,
  passwordValidators,
} from '../../../core/auth/password-policy';
import { getApiErrorMessage } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';

@Component({
  selector: 'app-register-page',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, UiButtonComponent, UiPanelComponent],
  templateUrl: './register.page.html',
  styleUrl: './register.page.scss',
})
export class RegisterPageComponent {
  private readonly formBuilder = inject(FormBuilder);
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly router = inject(Router);

  protected readonly submitting = signal(false);
  protected readonly errorMessage = signal<string | null>(null);
  protected readonly form = this.formBuilder.nonNullable.group(
    {
      name: ['', [Validators.required, Validators.minLength(2)]],
      email: ['', [Validators.required, Validators.email]],
      workspace_name: ['', [Validators.required, Validators.minLength(2)]],
      password: ['', passwordValidators],
      password_confirmation: ['', [Validators.required]],
    },
    {
      validators: passwordMatchValidator('password', 'password_confirmation'),
    },
  );

  private readonly passwordValue = toSignal(
    this.form.controls.password.valueChanges.pipe(
      startWith(this.form.controls.password.getRawValue()),
    ),
    { initialValue: this.form.controls.password.getRawValue() },
  );

  protected readonly passwordRules = computed(() => {
    const password = this.passwordValue();

    return [
      {
        label: 'At least 12 characters',
        valid: password.length >= 12,
      },
      {
        label: 'Contains uppercase and lowercase letters',
        valid: /[A-Z]/.test(password) && /[a-z]/.test(password),
      },
      {
        label: 'Contains a number',
        valid: /\d/.test(password),
      },
      {
        label: 'Contains a symbol',
        valid: /[^A-Za-z\d]/.test(password),
      },
    ];
  });

  protected async submit(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    this.submitting.set(true);
    this.errorMessage.set(null);

    try {
      await this.auth.register(this.form.getRawValue());

      this.notifications.success(
        'Workspace created',
        'Your free backup workspace is ready for onboarding.',
      );

      await this.router.navigate(['/app/dashboard']);
    } catch (error) {
      this.errorMessage.set(
        getApiErrorMessage(
          error,
          'We could not create the workspace right now.',
        ),
      );
    } finally {
      this.submitting.set(false);
    }
  }

  protected fieldError(
    field:
      | 'name'
      | 'email'
      | 'workspace_name'
      | 'password'
      | 'password_confirmation',
  ): string | null {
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

    if (control.hasError('minlength') && field === 'password') {
      return 'Use at least 12 characters.';
    }

    if (control.hasError('minlength')) {
      return 'Use at least 2 characters.';
    }

    if (control.hasError('pattern')) {
      return 'Add uppercase, lowercase, number, and symbol characters.';
    }

    return null;
  }
}
