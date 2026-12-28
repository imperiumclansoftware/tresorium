import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiBadge } from 'ic-angular-uikit';
import { subtitle } from '../core/format';
import { ItemSummary } from '../core/models';
import { Cover } from './cover';

/** Un objet posé sur l'étagère : couverture alignée en bas, trait de l'étagère, puis titre. */
@Component({
  selector: 'app-item-tile',
  imports: [RouterLink, UiBadge, Cover],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <a [routerLink]="['/objet', item().id]">
      <app-cover [kind]="item().kind" [title]="item().title" [photoId]="item().coverId" />
      <span class="text">
        <strong>{{ item().title }}</strong>
        @if (line()) { <span class="small muted">{{ line() }}</span> }
        @if (item().loan; as loan) { <ui-badge [tone]="loan.late ? 'danger' : 'warning'">{{ loan.late ? 'En retard' : 'Prêté' }}</ui-badge> }
        @else if (item().build === 'En cours') { <ui-badge>Montage en cours</ui-badge> }
        @if (item().quantity > 1) { <span class="small muted">{{ item().quantity }} exemplaires</span> }
      </span>
    </a>
  `,
  styles: `
    :host { display: block; min-width: 0; }
    a { display: grid; grid-template-rows: 11rem 1fr; height: 100%; color: inherit; text-decoration: none; }
    app-cover { padding: 0 var(--ui-space-2); border-bottom: 4px solid var(--app-shelf); transition: transform 0.15s; }
    a:hover strong { text-decoration: underline; }
    .text { display: grid; align-content: start; justify-items: start; gap: 2px; padding: var(--ui-space-2) var(--ui-space-2) 0; }
    strong { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: var(--ui-font-size-sm); line-height: 1.25; }
    .small { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 1; }
  `,
})
export class ItemTile {
  readonly item = input.required<ItemSummary>();
  protected readonly line = computed(() => subtitle(this.item()));
}
