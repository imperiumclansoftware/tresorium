import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiButton } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { CollectionApi } from '../../core/collection-api';
import { formatDate } from '../../core/format';
import { errorMessage, latest } from '../../core/latest';
import { ItemSummary, Loan } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { Cover } from '../../shared/cover';

type Row = Loan & { item: ItemSummary };

@Component({
  selector: 'app-loans',
  imports: [RouterLink, UiAlert, UiBadge, UiButton, Cover],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <h1>Prêts</h1>
      @if (resource.error(); as error) { <ui-alert tone="danger" [autoHide]="false">{{ message(error) }}</ui-alert> }
      @if (data(); as d) {
        <ul>
          @for (l of d.open; track l.id) {
            <li>
              <app-cover [kind]="l.item.kind" [title]="l.item.title" [photoId]="l.item.coverId" />
              <div>
                <a [routerLink]="['/objet', l.item.id]"><strong>{{ l.item.title }}</strong></a>
                <p>{{ l.borrower }}, depuis le {{ date(l.lentOn) }}</p>
                @if (l.dueOn) { <p class="small" [class.muted]="!l.late">Retour prévu le {{ date(l.dueOn) }} @if (l.late) { <ui-badge tone="danger">En retard</ui-badge> }</p> }
              </div>
              @if (auth.canEdit()) { <button type="button" uiButton size="sm" variant="outline" icon="undo-2" [disabled]="pending()" (click)="giveBack(l)">Rendu</button> }
            </li>
          } @empty {
            <li class="empty"><p>Aucun prêt en cours. Pour prêter un objet, ouvrez sa fiche.</p></li>
          }
        </ul>
        @if (d.returned.length) {
          <section>
            <h2>Rendus</h2>
            <ul class="past">
              @for (l of d.returned; track l.id) { <li><a [routerLink]="['/objet', l.item.id]">{{ l.item.title }}</a><span class="muted small">{{ l.borrower }}, rendu le {{ date(l.returnedOn ?? l.lentOn) }}</span></li> }
            </ul>
          </section>
        }
      }
    </div>
  `,
  styles: `
    .narrow { max-width: 48rem; }
    ul { padding: 0; margin: 0; list-style: none; }
    li:not(.empty) { display: grid; grid-template-columns: 3.5rem minmax(0, 1fr) auto; align-items: center; gap: var(--ui-space-3); padding: var(--ui-space-3) 0; border-top: 1px solid var(--ui-color-border); }
    li app-cover { height: 4.5rem; }
    li a { color: inherit; }
    .past li { grid-template-columns: minmax(0, 1fr) auto; }
    h2 { margin-bottom: var(--ui-space-2); }
  `,
})
export class LoansPage {
  private readonly api = inject(CollectionApi);
  private readonly notifier = inject(Notifier);
  protected readonly auth = inject(AuthService);
  protected readonly resource = httpResource<{ open: Row[]; returned: Row[] }>(() => '/api/loans');
  protected readonly data = latest(this.resource);
  protected readonly pending = signal(false);
  protected readonly message = errorMessage;
  protected readonly date = formatDate;

  protected giveBack(loan: Row): void {
    this.pending.set(true);
    this.api.giveBack(loan.id).subscribe({
      next: () => {
        this.pending.set(false);
        this.resource.reload();
        this.notifier.success(`« ${loan.item.title} » est revenu.`);
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }
}
