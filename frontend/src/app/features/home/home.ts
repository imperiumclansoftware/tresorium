import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiIcon } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { formatEuro, plural } from '../../core/format';
import { KINDS, KIND_KEYS } from '../../core/kinds';
import { errorMessage } from '../../core/latest';
import { Stats } from '../../core/models';
import { ItemTile } from '../../shared/item-tile';

@Component({
  selector: 'app-home',
  imports: [RouterLink, UiAlert, UiButton, UiIcon, ItemTile],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      @if (stats.error(); as error) { <ui-alert tone="danger" [autoHide]="false">{{ message(error) }}</ui-alert> }
      @if (stats.hasValue()) {
        <header class="page-head">
          <div>
            <h1>{{ total() ? plural(total(), 'objet') + ' dans la collection' : 'Votre collection est vide' }}</h1>
            @if (total()) {
              <p class="muted">Valeur connue : {{ euro(worth()) }}@if (unpriced()) {, sans compter {{ plural(unpriced(), 'objet') }} sans prix}</p>
            } @else {
              <p class="muted">{{ auth.canEdit() ? 'Commencez par scanner un code-barres ou par ajouter un objet à la main.' : 'Un gestionnaire du foyer peut ajouter les premiers objets.' }}</p>
            }
          </div>
          @if (auth.canEdit()) {
            <div class="row">
              <a uiButton icon="scan-barcode" routerLink="/scanner">Scanner</a>
              <a uiButton variant="outline" icon="plus" routerLink="/ajouter">Ajouter</a>
            </div>
          }
        </header>
        @if (stats.value().loans.late; as late) {
          <ui-alert tone="warning" [autoHide]="false">{{ plural(late, 'prêt') }} en retard. <a routerLink="/prets">Voir les prêts</a></ui-alert>
        }
        <ul class="kinds">
          @for (k of kinds(); track k.key) {
            <li>
              <a routerLink="/collection" [queryParams]="{ famille: k.key }">
                <span class="mark" [style.background]="'var(--kind-' + k.key + ')'"><ui-icon [name]="k.icon" size="1.4rem" /></span>
                <span><strong class="num">{{ k.count }}</strong><span class="small muted">{{ k.plural }}</span></span>
              </a>
            </li>
          }
        </ul>
        @if (stats.value().recent.length) {
          <section class="stack">
            <h2>Derniers ajouts</h2>
            <div class="shelf">@for (item of stats.value().recent; track item.id) { <app-item-tile [item]="item" /> }</div>
          </section>
        }
      }
    </div>
  `,
  styles: `
    .kinds { display: grid; gap: var(--ui-space-3); grid-template-columns: repeat(auto-fill, minmax(min(100%, 10.5rem), 1fr)); padding: 0; margin: 0; list-style: none; }
    .kinds a { display: flex; align-items: center; gap: var(--ui-space-3); height: 100%; padding: var(--ui-space-3); color: inherit; text-decoration: none; background: var(--ui-color-surface); border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-lg); }
    .kinds a:hover { border-color: var(--ui-color-border-strong); }
    .kinds a > span:last-child { display: grid; }
    .kinds strong { font-family: var(--app-font-title); font-size: 1.4rem; line-height: 1.1; }
    .mark { display: grid; place-items: center; width: 2.6rem; height: 2.6rem; color: #fff; border-radius: var(--ui-radius-md); }
  `,
})
export class Home {
  protected readonly auth = inject(AuthService);
  protected readonly stats = httpResource<Stats>(() => '/api/stats');
  protected readonly message = errorMessage;
  protected readonly plural = plural;
  protected readonly euro = formatEuro;

  private readonly rows = computed(() => (this.stats.hasValue() ? this.stats.value().kinds : []));
  protected readonly kinds = computed(() => KIND_KEYS.map((key) => ({ key, ...KINDS[key], count: this.rows().find((r) => r.kind === key)?.count ?? 0 })));
  protected readonly total = computed(() => this.rows().reduce((n, r) => n + r.count, 0));
  protected readonly worth = computed(() => this.rows().reduce((n, r) => n + r.value, 0));
  protected readonly unpriced = computed(() => this.rows().reduce((n, r) => n + r.unpriced, 0));
}
