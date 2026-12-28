import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { UiIcon, UiIconButton } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { NAV } from '../../core/nav';
import { Notifier } from '../../core/notifier';

/** Barre latérale sur grand écran, barre du bas sur mobile. */
@Component({
  selector: 'app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, UiIcon, UiIconButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <a class="skip" href="#contenu" (click)="skip($event, main)">Aller au contenu</a>
    <nav aria-label="Navigation principale">
      <div class="brand-row"><a class="brand" routerLink="/"><img src="icons/icon.svg" alt="" width="34" height="34" />Trésorium</a></div>
      @for (item of nav; track item.path) {
        <a class="link" [class.desktop]="!item.mobile" [routerLink]="item.path" routerLinkActive="active" ariaCurrentWhenActive="page" [routerLinkActiveOptions]="{ exact: item.path === '/' }">
          <ui-icon [name]="item.icon" size="1.3rem" /><span class="full">{{ item.label }}</span><span class="short">{{ item.mobile }}</span>
        </a>
      }
      <a class="link mobile-only" routerLink="/plus" routerLinkActive="active" ariaCurrentWhenActive="page"><ui-icon name="ellipsis" size="1.3rem" /><span>Plus</span></a>
      @if (auth.isAdmin()) {
        <a class="link desktop account" routerLink="/admin" routerLinkActive="active" ariaCurrentWhenActive="page"><ui-icon name="shield-check" size="1.3rem" /><span>Administration</span></a>
      }
      <a class="link desktop account" routerLink="/compte" routerLinkActive="active" ariaCurrentWhenActive="page"><ui-icon name="user" size="1.3rem" /><span>{{ auth.currentUser()?.displayName }}</span></a>
    </nav>
    <header class="mobile-bar">
      <a class="brand" routerLink="/"><img src="icons/icon.svg" alt="" width="28" height="28" />Trésorium</a>
      <a uiIconButton icon="user" label="Compte" routerLink="/compte"></a>
    </header>
    <main id="contenu" #main tabindex="-1"><router-outlet /></main>
    <div class="notice" role="status" aria-live="polite">
      @if (notifier.notice(); as notice) {
        <p [class]="notice.tone">
          <ui-icon [name]="notice.tone === 'success' ? 'check' : 'triangle-alert'" />{{ notice.text }}
          <button type="button" uiIconButton icon="x" size="sm" label="Fermer le message" [tooltip]="false" (click)="notifier.clear()"></button>
        </p>
      }
    </div>
  `,
  styleUrl: './shell.scss',
})
export class Shell {
  protected readonly auth = inject(AuthService);
  protected readonly notifier = inject(Notifier);
  protected readonly nav = NAV;

  /** Un lien d'ancre suivrait <base href> et quitterait la page : on déplace le focus nous-mêmes. */
  protected skip(event: Event, main: HTMLElement): void {
    event.preventDefault();
    main.focus();
  }
}
