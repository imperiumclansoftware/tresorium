import { HttpClient, httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiIconButton, UiTextField } from 'ic-angular-uikit';
import { Observable } from 'rxjs';
import { AuthService } from '../../core/auth.service';
import { plural } from '../../core/format';
import { errorMessage, latest } from '../../core/latest';
import { Place } from '../../core/models';
import { Notifier } from '../../core/notifier';

@Component({
  selector: 'app-places',
  imports: [ReactiveFormsModule, RouterLink, UiAlert, UiButton, UiIconButton, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <h1>Rangements</h1>
      @if (resource.error(); as error) { <ui-alert tone="danger" [autoHide]="false">{{ message(error) }}</ui-alert> }
      @if (auth.canEdit()) {
        <form class="panel stack" [formGroup]="form" (ngSubmit)="save()">
          <h2>{{ editing() ? 'Modifier le rangement' : 'Nouveau rangement' }}</h2>
          <div class="fields">
            <ui-text-field label="Pièce" placeholder="Salon" formControlName="room" />
            <ui-text-field label="Meuble, étagère ou boîte" placeholder="Vitrine du haut" formControlName="name" />
          </div>
          <div class="row">
            <button type="submit" uiButton [loading]="pending()">{{ editing() ? 'Enregistrer' : 'Ajouter' }}</button>
            @if (editing()) { <button type="button" uiButton variant="ghost" (click)="edit(null)">Annuler</button> }
          </div>
        </form>
      }
      @for (room of rooms(); track room.name) {
        <section>
          <h2>{{ room.name }}</h2>
          <ul>
            @for (p of room.places; track p.id) {
              <li>
                <a routerLink="/collection" [queryParams]="{ rangement: p.id }">{{ p.name }}</a>
                <span class="muted small">{{ plural(p.count ?? 0, 'objet') }}</span>
                @if (auth.canEdit()) {
                  @if (confirming() === p.id) {
                    <button type="button" uiButton size="sm" variant="danger" [disabled]="pending()" (click)="remove(p)">Supprimer le rangement</button>
                    <button type="button" uiButton size="sm" variant="ghost" (click)="confirming.set(null)">Annuler</button>
                  } @else {
                    <button type="button" uiIconButton size="sm" icon="pencil" [label]="'Modifier ' + p.name" (click)="edit(p)"></button>
                    <button type="button" uiIconButton size="sm" icon="trash-2" [label]="'Supprimer ' + p.name" (click)="confirming.set(p.id)"></button>
                  }
                }
              </li>
            }
          </ul>
        </section>
      } @empty {
        @if (data()) { <div class="empty"><p>Aucun rangement pour le moment.</p></div> }
      }
    </div>
  `,
  styles: `
    .narrow { max-width: 48rem; }
    ul { padding: 0; margin: var(--ui-space-2) 0 0; list-style: none; }
    li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--ui-space-2); min-height: 3rem; border-top: 1px solid var(--ui-color-border); }
    li a { margin-inline-end: auto; }
  `,
})
export class PlacesPage {
  private readonly http = inject(HttpClient);
  private readonly notifier = inject(Notifier);
  protected readonly auth = inject(AuthService);
  protected readonly resource = httpResource<{ items: Place[] }>(() => '/api/locations');
  protected readonly data = latest(this.resource);
  protected readonly editing = signal<Place | null>(null);
  protected readonly confirming = signal<string | null>(null);
  protected readonly pending = signal(false);
  protected readonly message = errorMessage;
  protected readonly plural = plural;
  protected readonly form = inject(FormBuilder).nonNullable.group({ room: ['', Validators.required], name: ['', Validators.required] });

  protected readonly rooms = computed(() => {
    const rooms = new Map<string, Place[]>();
    for (const place of this.data()?.items ?? []) rooms.set(place.room, [...(rooms.get(place.room) ?? []), place]);
    return [...rooms].map(([name, places]) => ({ name, places }));
  });

  protected edit(place: Place | null): void {
    this.editing.set(place);
    this.form.reset({ room: place?.room ?? '', name: place?.name ?? '' });
  }

  protected save(): void {
    this.form.markAllAsTouched();
    if (this.form.invalid) return;
    const place = this.editing();
    const input = this.form.getRawValue();
    this.run(place ? this.http.put(this.url(place), input) : this.http.post('/api/locations', input), 'Rangement enregistré.', () => {
      this.editing.set(null);
      // La pièce reste remplie : on ajoute souvent plusieurs étagères d'affilée.
      this.form.reset({ room: input.room, name: '' });
    });
  }

  protected remove(place: Place): void {
    this.run(this.http.delete(this.url(place)), 'Rangement supprimé. Ses objets restent dans la collection.', () => this.confirming.set(null));
  }

  private url(place: Place): string {
    return `/api/locations/${encodeURIComponent(place.id)}`;
  }

  private run(action: Observable<unknown>, success: string, after: () => void): void {
    this.pending.set(true);
    action.subscribe({
      next: () => {
        this.pending.set(false);
        after();
        this.resource.reload();
        this.notifier.success(success);
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }
}
