import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';

/**
 * Installation : création du premier administrateur, possible tant qu'aucun compte n'existe.
 * Le code d'installation est affiché dans les journaux du conteneur (lignes « INSTALLATION : »).
 */
@Component({
  selector: 'app-setup',
  imports: [ReactiveFormsModule, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <main>
      <img src="icons/icon.svg" alt="" width="72" height="72" />
      <h1>Bienvenue dans Trésorium</h1>
      @if (pending() === false) {
        <p class="muted">L’installation est déjà terminée.</p>
        <button type="button" uiButton (click)="toLogin()">Se connecter</button>
      } @else {
        <p class="muted">Créez le compte administrateur. Il pourra ensuite créer les comptes des autres personnes.</p>
        <form class="panel stack" [formGroup]="form" (ngSubmit)="submit()">
          <ui-text-field label="Code d’installation" formControlName="code" autocomplete="off" placeholder="XXXX-XXXX-XXXX-XXXX"
                         hint="Dans les journaux du conteneur : docker compose logs tresorium | grep INSTALLATION" />
          <ui-text-field label="E-mail" type="email" formControlName="email" autocomplete="username" />
          <ui-text-field label="Prénom ou nom affiché" formControlName="displayName" autocomplete="given-name" />
          <ui-text-field label="Mot de passe" type="password" formControlName="password" autocomplete="new-password" hint="12 caractères au moins, difficile à deviner." />
          <ui-text-field label="Confirmation du mot de passe" type="password" formControlName="confirm" autocomplete="new-password"
                         [error]="mismatch() ? 'Les deux mots de passe sont différents.' : null" />
          @if (error(); as message) {
            <ui-alert tone="danger" [autoHide]="false">{{ message }}</ui-alert>
          }
          <button type="submit" uiButton block size="lg" [loading]="busy()">Créer mon compte administrateur</button>
        </form>
      }
    </main>
  `,
  styles: `
    main { display: grid; justify-items: center; align-content: center; gap: var(--ui-space-3); min-height: 100dvh; padding: var(--ui-space-4); text-align: center; }
    h1 { margin: 0; }
    form { width: min(100%, 26rem); margin-top: var(--ui-space-2); text-align: start; }
  `,
})
export class SetupPage {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly pending = toSignal(this.auth.setupPending(), { initialValue: null });
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly mismatch = signal(false);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(64)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(180)]],
    displayName: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(40)]],
    password: ['', [Validators.required, Validators.minLength(12)]],
    confirm: ['', Validators.required],
  });

  protected toLogin(): void {
    void this.router.navigate(['/login']);
  }

  protected submit(): void {
    this.form.markAllAsTouched();
    const { confirm, ...values } = this.form.getRawValue();
    this.mismatch.set(confirm !== '' && confirm !== values.password);
    if (this.form.invalid || this.mismatch()) {
      this.error.set(this.form.controls.password.hasError('minlength') ? 'Le mot de passe doit faire au moins 12 caractères.' : 'Complète tous les champs.');
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.auth.setup(values).subscribe({
      next: () => void this.router.navigate(['/annees']),
      error: (e: unknown) => {
        this.busy.set(false);
        this.error.set(message(e));
      },
    });
  }
}

/** Message de l'API ({ error } ou violations de validation), sinon générique. */
function message(e: unknown): string {
  if (!(e instanceof HttpErrorResponse)) return 'Erreur inattendue : réessaie.';
  if (e.status === 429) return 'Trop d’essais : réessaie dans quelques minutes.';
  const body: unknown = e.error;
  if (body && typeof body === 'object') {
    if ('error' in body && typeof body.error === 'string') return body.error;
    if ('violations' in body && Array.isArray(body.violations)) {
      const titles = body.violations.map((v: unknown) => (v && typeof v === 'object' && 'title' in v && typeof v.title === 'string' ? v.title : '')).filter((t: string) => t !== '');
      if (titles.length) return titles.join(' ');
    }
  }
  return 'Installation impossible pour le moment : réessaie.';
}
