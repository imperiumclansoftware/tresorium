import { HttpClient, httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { UiAlert, UiButton, UiDialog, UiDialogFooter, UiIconButton, UiSelect, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { Account, Role } from '../../core/models';
import { ROLES } from '../../core/roles';
import { Notifier } from '../../core/notifier';

@Component({
  selector: 'app-admin',
  imports: [ReactiveFormsModule, UiAlert, UiButton, UiDialog, UiDialogFooter, UiIconButton, UiSelect, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <h1>Administration</h1>
      @if (users.error()) {
        <ui-alert tone="danger" [autoHide]="false">Cette page est réservée aux administrateurs.</ui-alert>
      } @else {
        <form class="panel stack" [formGroup]="form" (ngSubmit)="create()">
          <h2>Nouveau compte</h2>
          <div class="fields">
            <ui-text-field label="E-mail" type="email" autocomplete="off" formControlName="email" />
            <ui-text-field label="Nom affiché" autocomplete="off" formControlName="displayName" />
          </div>
          <ui-select label="Rôle" [options]="roles" formControlName="role" hint="Le lecteur consulte. Le gestionnaire modifie la collection. L’administrateur gère aussi les comptes et les sources." />
          <div><button type="submit" uiButton icon="plus">Créer le compte</button></div>
        </form>
        @if (users.hasValue()) {
          <ul>
            @for (u of users.value().items; track u.id) {
              <li>
                <div><strong>{{ u.displayName }}</strong><p class="small muted">{{ u.email }}</p></div>
                @if (confirming() === u.id) {
                  <button type="button" uiButton variant="danger" size="sm" (click)="remove(u)">Supprimer le compte</button>
                  <button type="button" uiButton variant="ghost" size="sm" (click)="confirming.set(null)">Annuler</button>
                } @else {
                  <ui-select [ariaLabel]="'Rôle de ' + u.displayName" [options]="roles" [value]="u.role" [disabled]="u.id === auth.currentUser()?.id" (selectionChange)="setRole(u, $event?.value)" />
                  <button type="button" uiIconButton icon="key-round" [label]="'Nouveau mot de passe pour ' + u.displayName" (click)="reset(u)"></button>
                  <button type="button" uiIconButton icon="trash-2" [label]="'Supprimer ' + u.displayName" [disabled]="u.id === auth.currentUser()?.id" (click)="confirming.set(u.id)"></button>
                }
              </li>
            }
          </ul>
        }
        <section class="panel stack">
          <h2>Sources en ligne</h2>
          <p class="muted">La BnF, Open Library et MusicBrainz fonctionnent sans clé. Une clé gratuite ajoute les affiches de films, les sets LEGO et les jeux.</p>
          @if (sources.hasValue()) {
            @for (s of sourceList; track s.name) {
              <form class="source" (submit)="$event.preventDefault(); saveSource(s.name, field)">
                <ui-text-field #field type="password" autocomplete="off" [label]="s.label" [hint]="s.hint" [placeholder]="sources.value()[s.name] ? 'Clé enregistrée' : ''" />
                <button type="submit" uiButton variant="outline">Enregistrer</button>
                @if (sources.value()[s.name]) { <button type="button" uiIconButton icon="trash-2" [label]="'Retirer : ' + s.label" (click)="putSource(s.name, '')"></button> }
              </form>
            }
          }
          <p class="small muted">Ce produit utilise l’API TMDB, mais n’est ni approuvé ni certifié par TMDB. Données de jeux : IGDB. Sets LEGO : Rebrickable. LEGO est une marque du groupe LEGO, qui ne parraine pas cette application.</p>
        </section>
      }
    </div>
    <ui-dialog size="sm" [title]="'Mot de passe provisoire'" [open]="secret() !== null" [closeOnBackdrop]="false" (closed)="secret.set(null)">
      <div class="stack">
        <p>Transmettez-le à {{ secretFor() }}. Il ne sera plus affiché ensuite.</p>
        <code>{{ secret() }}</code>
        <p class="small muted">La personne peut le changer depuis la page Compte.</p>
      </div>
      <div uiDialogFooter><button type="button" uiButton (click)="secret.set(null)">C’est noté</button></div>
    </ui-dialog>
  `,
  styles: `
    .narrow { max-width: 48rem; }
    ul { padding: 0; margin: 0; list-style: none; }
    li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--ui-space-2); padding: var(--ui-space-3) 0; border-top: 1px solid var(--ui-color-border); }
    li > div { flex: 1 1 14rem; }
    .source { display: flex; flex-wrap: wrap; align-items: center; gap: var(--ui-space-2); }
    .source ui-text-field { flex: 1 1 16rem; }
    code { padding: var(--ui-space-3); font-family: var(--ui-font-family-mono); font-size: 1.1rem; user-select: all; background: var(--ui-color-surface-sunken); border-radius: var(--ui-radius-md); }
  `,
})
export class Admin {
  private readonly http = inject(HttpClient);
  private readonly notifier = inject(Notifier);
  protected readonly auth = inject(AuthService);

  protected readonly users = httpResource<{ items: Account[] }>(() => '/api/admin/users');
  protected readonly confirming = signal<string | null>(null);
  protected readonly secret = signal<string | null>(null);
  protected readonly secretFor = signal('');
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    displayName: ['', [Validators.required, Validators.minLength(2)]],
    role: ['reader' as Role, Validators.required],
  });

  protected create(): void {
    this.form.markAllAsTouched();
    if (this.form.invalid) return;
    const input = this.form.getRawValue();
    this.http.post<{ temporaryPassword: string }>('/api/admin/users', input).subscribe({
      next: (r) => {
        this.reveal(input.displayName, r.temporaryPassword);
        this.form.reset();
        this.users.reload();
      },
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  protected readonly roles = ROLES;
  protected readonly sources = httpResource<Record<string, boolean>>(() => '/api/admin/sources');
  protected readonly sourceList = [
    { name: 'tmdb_token', label: 'TMDB, jeton d’accès en lecture', hint: 'Films et séries. themoviedb.org, Paramètres, API.' },
    { name: 'rebrickable_key', label: 'Rebrickable, clé', hint: 'Sets LEGO. rebrickable.com, Settings, API.' },
    { name: 'igdb_client_id', label: 'IGDB, Client ID', hint: 'Jeux vidéo. dev.twitch.tv, Applications.' },
    { name: 'igdb_client_secret', label: 'IGDB, Client Secret', hint: 'Au même endroit que le Client ID.' },
  ];

  protected setRole(user: Account, role: Role | undefined): void {
    if (!role || role === user.role) return;
    this.http.put(`/api/admin/users/${encodeURIComponent(user.id)}/role`, { role }).subscribe({
      next: () => this.notifier.success(`Rôle de ${user.displayName} changé.`),
      error: (e: unknown) => this.notifier.error(e),
      complete: () => this.users.reload(),
    });
  }

  protected saveSource(name: string, field: UiTextField): void {
    const value = field.value().trim();
    if (value) this.putSource(name, value);
    field.value.set('');
  }

  protected putSource(name: string, value: string): void {
    this.http.put(`/api/admin/sources/${encodeURIComponent(name)}`, { value }).subscribe({
      next: () => {
        this.notifier.success(value ? 'Clé enregistrée.' : 'Clé retirée.');
        this.sources.reload();
      },
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  protected reset(user: Account): void {
    this.http.post<{ temporaryPassword: string }>(`/api/admin/users/${encodeURIComponent(user.id)}/password`, null).subscribe({
      next: (r) => this.reveal(user.displayName, r.temporaryPassword),
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  protected remove(user: Account): void {
    this.http.delete(`/api/admin/users/${encodeURIComponent(user.id)}`).subscribe({
      next: () => {
        this.confirming.set(null);
        this.users.reload();
        this.notifier.success(`Compte de ${user.displayName} supprimé.`);
      },
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  private reveal(name: string, password: string): void {
    this.secretFor.set(name);
    this.secret.set(password);
  }
}
