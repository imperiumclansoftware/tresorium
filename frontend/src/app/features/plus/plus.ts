import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiIcon } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { NAV } from '../../core/nav';

@Component({
  selector: 'app-plus',
  imports: [RouterLink, UiIcon],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <h1>Toutes les pages</h1>
      <ul>
        @for (item of nav; track item.path) { <li><a [routerLink]="item.path"><ui-icon [name]="item.icon" size="1.3rem" />{{ item.label }}</a></li> }
        <li><a routerLink="/compte"><ui-icon name="user" size="1.3rem" />Compte</a></li>
        @if (auth.isAdmin()) { <li><a routerLink="/admin"><ui-icon name="shield-check" size="1.3rem" />Administration</a></li> }
      </ul>
    </div>
  `,
  styles: `
    ul { padding: 0; margin: 0; list-style: none; border-top: 1px solid var(--ui-color-border); }
    a { display: flex; align-items: center; gap: var(--ui-space-3); min-height: 3.25rem; color: inherit; text-decoration: none; border-bottom: 1px solid var(--ui-color-border); }
  `,
})
export class PlusPage {
  protected readonly auth = inject(AuthService);
  protected readonly nav = NAV.filter((item) => !item.mobile);
}
