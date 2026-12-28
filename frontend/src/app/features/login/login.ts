import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiTextField } from 'ic-angular-uikit';
import { HttpErrorResponse } from '@angular/common/http';
import { AuthService } from '../../core/auth.service';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <main>
      <img src="icons/icon.svg" alt="" width="72" height="72" />
      <h1>Trésorium</h1>
      <p class="muted">Films, livres, BD, jeux, disques, LEGO et statuettes du foyer.</p>
      @if (serverIssue(); as issue) {
        <ui-alert tone="danger" [autoHide]="false" class="issue">{{ issue }}</ui-alert>
      }
      <form class="panel stack" [formGroup]="form" (ngSubmit)="submit()">
        <ui-text-field label="E-mail" type="email" formControlName="email" autocomplete="username" />
        <ui-text-field label="Mot de passe" type="password" formControlName="password" autocomplete="current-password" />
        @if (error(); as message) {
          <ui-alert tone="danger" [autoHide]="false">{{ message }}</ui-alert>
        }
        <button type="submit" uiButton block size="lg" [loading]="pending()">Se connecter</button>
      </form>
      <p class="muted small">Pas de compte ? Demandez à l’administrateur de vous en créer un.</p>
    </main>
  `,
  styles: `
    main { display: grid; justify-items: center; align-content: center; gap: var(--ui-space-3); min-height: 100dvh; padding: var(--ui-space-4); text-align: center; }
    form { width: min(100%, 24rem); margin-top: var(--ui-space-4); text-align: start; }
    .issue { width: min(100%, 32rem); text-align: start; }
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly error = signal<string | null>(null);
  /** Le serveur ne répond pas : souvent un accès en HTTP ou un proxy dont le HTTPS n'est pas reconnu. */
  protected readonly serverIssue = signal<string | null>(null);
  protected readonly pending = signal(false);
  constructor() {
    // Le cookie CSRF est posé par la première réponse de l'API : sans cet appel, une page de connexion
    // ouverte directement (favori, lien) refuserait le premier essai. Aucun compte encore : installation.
    this.auth.setupPending().subscribe({ next: (pending) => pending && void this.router.navigate(['/installation']), error: () => this.serverIssue.set(serverIssue()) });
  }

  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  protected submit(): void {
    this.form.markAllAsTouched();
    if (this.form.invalid) return;
    const { email, password } = this.form.getRawValue();
    this.pending.set(true);
    this.error.set(null);
    this.auth.login(email, password).subscribe({
      next: () => void this.router.navigate(['/']),
      error: (error: unknown) => {
        // Message générique : ne révèle pas si le compte existe.
        this.error.set(error instanceof HttpErrorResponse && error.status === 401 ? 'E-mail ou mot de passe incorrect. Après 5 essais, il faut patienter 15 minutes.' : 'Connexion impossible pour le moment. Réessayez.');
        this.pending.set(false);
        this.form.controls.password.reset();
      },
    });
  }
}

/** Explication quand l'API ne répond pas (elle redirige toute requête HTTP vers HTTPS). */
function serverIssue(): string {
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname);
  if (location.protocol === 'http:' && !local) {
    return `Trésorium doit être ouvert en HTTPS : le serveur refuse les connexions en HTTP (mots de passe et session protégés). Passez par votre reverse proxy HTTPS, par exemple https://${location.host.replace(/:\d+$/, '')}.`;
  }
  return 'Le serveur ne répond pas. Derrière un reverse proxy HTTPS, vérifiez qu’il transmet l’en-tête X-Forwarded-Proto et que son adresse est autorisée par TRUSTED_PROXIES (réseaux privés par défaut). Les journaux du conteneur en disent plus.';
}
