import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiDialog, UiDialogFooter, UiIconButton, UiTextField } from 'ic-angular-uikit';
import { Observable } from 'rxjs';
import { AuthService } from '../../core/auth.service';
import { CollectionApi } from '../../core/collection-api';
import { parseNumber, plural } from '../../core/format';
import { errorMessage, latest } from '../../core/latest';
import { Series } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { Cover } from '../../shared/cover';
import { ranges } from './ranges';

@Component({
  selector: 'app-series',
  imports: [ReactiveFormsModule, RouterLink, UiAlert, UiButton, UiDialog, UiDialogFooter, UiIconButton, UiTextField, Cover],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <header class="page-head">
        <h1>Séries</h1>
        @if (incomplete()) { <p class="muted">{{ plural(incomplete(), 'série incomplète', 'séries incomplètes') }}</p> }
      </header>
      @if (resource.error(); as error) { <ui-alert tone="danger" [autoHide]="false">{{ message(error) }}</ui-alert> }
      @if (list(); as series) {
        <ul>
          @for (s of series; track s.id) {
            <li class="panel">
              <app-cover [kind]="s.kind" [title]="s.name" [photoId]="s.coverId" />
              <div class="stack body">
                <div class="page-head">
                  <div>
                    <h2><a routerLink="/collection" [queryParams]="{ serie: s.id }">{{ s.name }}</a></h2>
                    <p class="muted small">{{ s.total ? s.owned.length + ' tomes sur ' + s.total : plural(s.items, 'objet') }}</p>
                  </div>
                  @if (auth.canEdit()) { <button type="button" uiIconButton icon="pencil" size="sm" [label]="'Modifier la série ' + s.name" (click)="edit(s)"></button> }
                </div>
                @if (s.missing.length) {
                  <p>{{ s.missing.length > 1 ? 'Tomes manquants' : 'Tome manquant' }} : <strong class="num">{{ ranges(s.missing) }}</strong></p>
                  @if (auth.canEdit()) { <div><button type="button" uiButton size="sm" variant="outline" icon="heart" [disabled]="pending()" (click)="wish(s)">Ajouter aux souhaits</button></div> }
                }
                @if (s.wished.length) { <p class="small muted">{{ s.wished.length > 1 ? 'Souhaités' : 'Souhaité' }} : {{ ranges(s.wished) }}</p> }
              </div>
            </li>
          } @empty {
            <li class="empty"><p>Aucune série. Indiquez une série et un numéro de tome sur une fiche pour suivre les manquants.</p></li>
          }
        </ul>
      }
    </div>
    <ui-dialog size="sm" [title]="'Modifier la série'" [open]="editing() !== null" (closed)="editing.set(null)">
      <form id="serie" class="stack" [formGroup]="form" (ngSubmit)="save()">
        <ui-text-field label="Nom" formControlName="name" />
        <ui-text-field label="Nombre de tomes parus" hint="Laissez vide si vous l’ignorez : seuls les trous avant votre dernier tome seront signalés." formControlName="total" />
      </form>
      <div uiDialogFooter><button type="submit" form="serie" uiButton [loading]="pending()">Enregistrer</button></div>
    </ui-dialog>
  `,
  styles: `
    ul { display: grid; gap: var(--ui-space-3); grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); padding: 0; margin: 0; list-style: none; }
    li.panel { display: grid; grid-template-columns: 5rem minmax(0, 1fr); gap: var(--ui-space-4); align-items: start; }
    li app-cover { --cover-max: 8rem; }
    .body { gap: var(--ui-space-2); }
    .page-head { flex-wrap: nowrap; align-items: start; }
    h2 a { color: inherit; }
  `,
})
export class SeriesPage {
  private readonly api = inject(CollectionApi);
  private readonly notifier = inject(Notifier);
  protected readonly auth = inject(AuthService);

  protected readonly resource = httpResource<{ items: Series[] }>(() => '/api/series');
  private readonly data = latest(this.resource);
  protected readonly list = computed(() => this.data()?.items);
  protected readonly incomplete = computed(() => this.list()?.filter((s) => s.missing.length > 0).length ?? 0);
  protected readonly editing = signal<Series | null>(null);
  protected readonly pending = signal(false);
  protected readonly message = errorMessage;
  protected readonly plural = plural;
  protected readonly ranges = ranges;
  protected readonly form = inject(FormBuilder).nonNullable.group({ name: ['', Validators.required], total: ['', Validators.pattern(/^\s*\d{0,4}\s*$/)] });

  protected edit(series: Series): void {
    this.form.reset({ name: series.name, total: series.total === null ? '' : String(series.total) });
    this.editing.set(series);
  }

  protected save(): void {
    const series = this.editing();
    this.form.markAllAsTouched();
    if (!series || this.form.invalid) return;
    const { name, total } = this.form.getRawValue();
    this.run(this.api.updateSeries(series.id, { name, total: parseNumber(total) }), 'Série enregistrée.');
  }

  protected wish(series: Series): void {
    this.run(this.api.wishMissing(series.id), `${plural(series.missing.length, 'tome')} dans les souhaits.`);
  }

  private run(action: Observable<Series>, success: string): void {
    this.pending.set(true);
    action.subscribe({
      next: () => {
        this.pending.set(false);
        this.editing.set(null);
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
