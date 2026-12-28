import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, input } from '@angular/core';
import { Params, Router, RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiPager, UiSelect, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { plural } from '../../core/format';
import { KINDS, KIND_KEYS, isKind } from '../../core/kinds';
import { errorMessage, latest } from '../../core/latest';
import { ItemPage, Place, Status } from '../../core/models';
import { ItemTile } from '../../shared/item-tile';

const TYPING_MS = 250;
/** Valeur des filtres « Sans rangement » et « Sans support » dans l'adresse. */
const NONE = 'aucun';

const hasSupport = (kind: string | null | undefined): boolean => !isKind(kind) || KINDS[kind].fields.some((f) => f.key === 'support' || f.key === 'platform');

/** Collection (ou souhaits). Les filtres sont dans l'adresse : retour arrière et liens partagés les gardent. */
@Component({
  selector: 'app-collection',
  imports: [RouterLink, UiAlert, UiButton, UiPager, UiSelect, UiTextField, ItemTile],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <header class="page-head">
        <h1>{{ wished() ? 'Souhaits' : 'Collection' }}</h1>
        @if (auth.canEdit()) { <a uiButton icon="plus" routerLink="/ajouter" [queryParams]="wished() ? { souhait: 1 } : {}">{{ wished() ? 'Ajouter un souhait' : 'Ajouter' }}</a> }
      </header>
      <div class="filters">
        <ui-text-field class="search" type="search" ariaLabel="Rechercher" placeholder="Titre, série, auteur, code-barres…" prefixIcon="search" clearable [value]="q() ?? ''" (valueChange)="type($event)" />
        <ui-select ariaLabel="Famille" [options]="kindOptions" [value]="famille() ?? ''" (selectionChange)="chooseKind($event?.value || null)" />
        @if (!wished()) { <ui-select ariaLabel="Rangement" [options]="placeOptions()" [value]="rangement() ?? ''" (selectionChange)="go({ rangement: $event?.value || null })" /> }
        @if (withSupport()) { <ui-select ariaLabel="Support" [options]="supportOptions()" [value]="support() ?? ''" (selectionChange)="go({ support: $event?.value || null })" /> }
        <ui-select ariaLabel="Tri" [options]="sorts" [value]="tri() ?? 'title'" (selectionChange)="go({ tri: $event?.value === 'title' ? null : $event?.value })" />
      </div>
      @if (result.error(); as error) { <ui-alert tone="danger" [autoHide]="false">{{ message(error) }}</ui-alert> }
      @if (data(); as p) {
        <p class="muted small" role="status">{{ plural(p.total, wished() ? 'souhait' : 'fiche') }}</p>
        @if (p.items.length) {
          <div class="shelf">@for (item of p.items; track item.id) { <app-item-tile [item]="item" /> }</div>
          @if (p.total > p.pageSize) {
            <ui-pager [page]="number()" [pageSize]="p.pageSize" [pageSizeOptions]="[]" [total]="p.total" itemLabel="fiches" itemLabelSingular="fiche" (pageChange)="go({ page: $event > 1 ? $event : null }, true)" />
          }
        } @else {
          <div class="empty">
            @if (filtered()) {
              <p>Rien ne correspond à ces filtres.</p>
              <button type="button" uiButton variant="outline" (click)="reset()">Effacer les filtres</button>
            } @else {
              <p>{{ wished() ? 'Aucun souhait pour le moment.' : 'La collection est vide pour le moment.' }}</p>
            }
          </div>
        }
      }
    </div>
  `,
  styles: `
    .filters { display: grid; gap: var(--ui-space-2); grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr)); }
    .search { grid-column: 1 / -1; }
    @media (min-width: 90rem) { .filters { grid-template-columns: 2fr; grid-auto-columns: minmax(0, 1fr); grid-auto-flow: column; } .search { grid-column: auto; } }
  `,
})
export class CollectionPage {
  private readonly router = inject(Router);
  protected readonly auth = inject(AuthService);

  /** Donnée de route : « wished » sur la page Souhaits. */
  readonly status = input<Status>();
  readonly q = input<string>();
  readonly famille = input<string>();
  readonly rangement = input<string>();
  readonly support = input<string>();
  readonly serie = input<string>();
  readonly tri = input<string>();
  readonly page = input<string>();

  protected readonly message = errorMessage;
  protected readonly plural = plural;
  protected readonly wished = computed(() => this.status() === 'wished');
  protected readonly number = computed(() => Math.max(1, Number(this.page()) || 1));
  protected readonly filtered = computed(() => Boolean(this.q() || this.famille() || this.rangement() || this.noSupport() || this.serie()));

  protected readonly kindOptions = [{ value: '', label: 'Toutes les familles' }, ...KIND_KEYS.map((k) => ({ value: k as string, label: KINDS[k].plural }))];
  protected readonly sorts = [
    { value: 'title', label: 'Par titre' },
    { value: 'recent', label: 'Derniers ajouts' },
    { value: 'value', label: 'Par valeur' },
    { value: 'year', label: 'Par année' },
  ];

  private readonly places = httpResource<{ items: Place[] }>(() => '/api/locations');
  protected readonly placeOptions = computed(() => [
    { value: '', label: 'Partout' },
    { value: NONE, label: 'Sans rangement' },
    ...(this.places.hasValue() ? this.places.value().items.map((p) => ({ value: p.id, label: p.name, group: p.room })) : []),
  ]);

  /** Films et disques ont un support, les jeux une console ; les autres familles n'ont pas ce filtre. */
  protected readonly withSupport = computed(() => hasSupport(this.famille()));
  protected readonly noSupport = computed(() => this.withSupport() && this.support() === NONE);
  protected readonly supportOptions = computed(() =>
    this.famille() === 'game'
      ? [{ value: '', label: 'Toutes les consoles' }, { value: NONE, label: 'Sans console' }]
      : [{ value: '', label: 'Tous les supports' }, { value: NONE, label: 'Sans support' }],
  );

  protected readonly result = httpResource<ItemPage>(() => {
    const kind = this.famille();
    const place = this.rangement();
    const unplaced = place === NONE;
    const filters = { q: this.q(), kind: isKind(kind) ? kind : undefined, location: unplaced ? undefined : place, noLocation: unplaced ? 1 : 0, noSupport: this.noSupport() ? 1 : 0, series: this.serie(), sort: this.tri(), page: this.number() };
    return { url: '/api/items', params: { status: this.status() ?? 'owned', ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) as Record<string, string | number> } };
  });
  protected readonly data = latest(this.result);

  private typing?: ReturnType<typeof setTimeout>;

  constructor() {
    inject(DestroyRef).onDestroy(() => clearTimeout(this.typing));
  }

  protected type(q: string): void {
    clearTimeout(this.typing);
    if (q === (this.q() ?? '')) return;
    this.typing = setTimeout(() => this.go({ q: q || null }), TYPING_MS);
  }

  protected chooseKind(famille: string | null): void {
    this.go({ famille, ...(hasSupport(famille) ? {} : { support: null }) });
  }

  /** Un nouveau filtre ramène à la première page. */
  protected go(params: Params, keepHistory = false): void {
    void this.router.navigate([], { queryParams: { page: null, ...params }, queryParamsHandling: 'merge', replaceUrl: !keepHistory });
  }

  protected reset(): void {
    void this.router.navigate([], { queryParams: {} });
  }
}
