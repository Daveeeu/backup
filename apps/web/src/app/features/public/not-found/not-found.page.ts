import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';

@Component({
  selector: 'app-not-found-page',
  standalone: true,
  imports: [RouterLink, UiPanelComponent],
  templateUrl: './not-found.page.html',
  styleUrl: './not-found.page.scss',
})
export class NotFoundPageComponent {}
