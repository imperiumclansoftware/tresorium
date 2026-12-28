import { ChangeDetectionStrategy, Component, effect, inject, input, linkedSignal, output, signal, untracked } from '@angular/core';
import { UiAlert, UiButton, UiTextField } from 'ic-angular-uikit';
import { CollectionApi } from '../core/collection-api';
import { Kind } from '../core/kinds';
import { errorMessage } from '../core/latest';
import { CoverResult, ItemSummary } from '../core/models';
import { Cover } from './cover';

/** Recherche la plus parlante pour les sources : numéro de set LEGO, « Thorgal 25 » pour un tome, sinon le titre. */
export function coverQuery(item: Pick<ItemSummary, 'kind' | 'title' | 'seriesName' | 'volume' | 'reference'>): string {
  if (item.kind === 'lego' && item.reference) return item.reference;
  if (item.kind !== 'video' && item.seriesName && item.volume !== null) return `${item.seriesName} ${item.volume}`;
  return item.title;
}

/** Images proposées par les sources en ligne ; la recherche part toute seule avec le titre reçu. */
@Component({
  selector: 'app-cover-picker',
  imports: [UiAlert, UiButton, UiTextField, Cover],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="search">
      <ui-text-field label="Titre à chercher" type="search" [(value)]="query" (keydown.enter)="$event.preventDefault(); search()" />
      <button type="button" uiButton variant="outline" icon="search" [loading]="searching()" (click)="search()">Chercher</button>
    </div>
    @if (failure(); as text) { <ui-alert tone="danger" [autoHide]="false">{{ text }}</ui-alert> }
    @if (result(); as r) {
      @if (r.missingKey) { <ui-alert tone="warning" [autoHide]="false">Les images de cette famille viennent de {{ r.missingKey }}, dont la clé manque ou est incomplète. Un administrateur peut la saisir dans Administration.</ui-alert> }
      @if (r.unavailable.length) { <ui-alert tone="warning" [autoHide]="false">Source indisponible pour le moment : {{ r.unavailable.join(', ') }}.</ui-alert> }
      @if (r.items.length) {
        <ul>
          @for (s of r.items; track $index) {
            <li><button type="button" (click)="picked.emit(s.coverUrl ?? '')"><app-cover [kind]="s.kind" [title]="s.title" [remoteUrl]="s.coverUrl" /><span class="small">{{ s.title }}@if (s.year) { ({{ s.year }})}</span></button></li>
          }
        </ul>
      } @else if (!r.missingKey) {
        <p class="muted" role="status">Aucune image trouvée. Essayez un titre plus court, ou ajoutez une photo.</p>
      }
    }
  `,
  styles: `
    :host { display: grid; gap: var(--ui-space-3); grid-template-columns: minmax(0, 1fr); }
    .search { display: flex; align-items: end; gap: var(--ui-space-2); }
    .search ui-text-field { flex: 1; min-width: 0; }
    ul { display: grid; gap: var(--ui-space-3); grid-template-columns: repeat(auto-fill, minmax(6.5rem, 1fr)); max-height: 26rem; padding: 2px; margin: 0; overflow-y: auto; list-style: none; }
    li button { display: grid; grid-template-rows: 9rem auto; gap: var(--ui-space-1); width: 100%; padding: var(--ui-space-1); color: inherit; font: inherit; text-align: center; background: none; border: 0; border-radius: var(--ui-radius-md); cursor: pointer; }
    li button:hover { background: var(--ui-color-hover); }
  `,
})
export class CoverPicker {
  private readonly api = inject(CollectionApi);
  readonly kind = input.required<Kind>();
  readonly title = input.required<string>();
  /** Adresse de l'image choisie. */
  readonly picked = output<string>();

  protected readonly query = linkedSignal(() => this.title());
  protected readonly searching = signal(false);
  protected readonly failure = signal<string | null>(null);
  protected readonly result = signal<CoverResult | null>(null);

  constructor() {
    effect(() => {
      this.title();
      this.kind();
      untracked(() => this.search());
    });
  }

  protected search(): void {
    const q = this.query().trim();
    if (q.length < 2) return;
    this.searching.set(true);
    this.failure.set(null);
    this.api.covers(q, this.kind()).subscribe({
      next: (r) => {
        this.searching.set(false);
        this.result.set(r);
      },
      error: (e: unknown) => {
        this.searching.set(false);
        this.failure.set(errorMessage(e));
      },
    });
  }
}
