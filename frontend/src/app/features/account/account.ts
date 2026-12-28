import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ThemeService, UiButton, UiSelect, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { ROLES } from '../../core/roles';
import { Notifier } from '../../core/notifier';

@Component({
  selector: 'app-account',
  imports: [ReactiveFormsModule, RouterLink, UiButton, UiSelect, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <header class="page-head">
        <div><h1>Compte</h1><p class="muted">{{ auth.currentUser()?.email }}, {{ roleLabel() }}</p></div>
        <div class="row">
          @if (auth.isAdmin()) { <a uiButton variant="outline" icon="shield-check" routerLink="/admin">Administration</a> }
          <button type="button" uiButton variant="outline" icon="log-out" (click)="logout()">Se déconnecter</button>
        </div>
      </header>

      <form class="panel stack" [formGroup]="profile" (ngSubmit)="saveProfile()">
        <h2>Profil</h2>
        <ui-text-field label="Prénom ou surnom" formControlName="displayName" />
        <div><button type="submit" uiButton>Enregistrer</button></div>
      </form>

      <section class="panel stack">
        <h2>Apparence</h2>
        <ui-select label="Thème" [options]="themes" [value]="theme.preference()" (selectionChange)="theme.setTheme($event?.value ?? 'system')" />
      </section>

      <form class="panel stack" [formGroup]="password" (ngSubmit)="savePassword()">
        <h2>Mot de passe</h2>
        <ui-text-field label="Mot de passe actuel" type="password" autocomplete="current-password" formControlName="current" />
        <ui-text-field label="Nouveau mot de passe" type="password" autocomplete="new-password" hint="12 caractères au minimum." formControlName="next" />
        <div><button type="submit" uiButton icon="key-round" [loading]="pending()">Changer le mot de passe</button></div>
      </form>
    </div>
  `,
  styles: `
    .narrow { max-width: 46rem; }
  `,
})
export class AccountPage {
  protected readonly auth = inject(AuthService);
  protected readonly theme = inject(ThemeService);
  private readonly notifier = inject(Notifier);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly themes = [
    { value: 'system', label: 'Comme l’appareil' },
    { value: 'light', label: 'Clair' },
    { value: 'dark', label: 'Sombre' },
  ];
  protected readonly roleLabel = () => ROLES.find((r) => r.value === this.auth.currentUser()?.role)?.label.toLowerCase();
  protected readonly pending = signal(false);

  protected readonly profile = this.fb.group({ displayName: [this.auth.currentUser()?.displayName ?? '', [Validators.required, Validators.minLength(2)]] });
  protected readonly password = this.fb.group({ current: ['', Validators.required], next: ['', [Validators.required, Validators.minLength(12)]] });

  protected saveProfile(): void {
    if (this.profile.invalid) return;
    this.auth.updateProfile(this.profile.getRawValue()).subscribe({ next: () => this.notifier.success('Profil enregistré.'), error: (e: unknown) => this.notifier.error(e) });
  }

  protected savePassword(): void {
    this.password.markAllAsTouched();
    if (this.password.invalid) return;
    const { current, next } = this.password.getRawValue();
    this.pending.set(true);
    this.auth.updatePassword(current, next).subscribe({
      next: () => {
        this.pending.set(false);
        this.password.reset();
        this.notifier.success('Mot de passe changé.');
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }

  /** Rechargement complet : aucune donnée ne reste en mémoire pour la personne suivante. */
  protected logout(): void {
    this.auth.logout().subscribe({ next: () => location.assign(document.baseURI), error: (e: unknown) => this.notifier.error(e) });
  }
}
