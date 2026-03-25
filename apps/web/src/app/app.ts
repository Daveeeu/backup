import { Component } from '@angular/core';
import { RouterOutlet } from '@angular/router';
import { ToastViewportComponent } from './core/notifications/toast-viewport.component';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [RouterOutlet, ToastViewportComponent],
  templateUrl: './app.html',
  styleUrl: './app.scss',
})
export class App {}
