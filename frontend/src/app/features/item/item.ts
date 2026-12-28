import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, input, linkedSignal, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiButton, UiDialog, UiIconButton, UiSelect } from 'ic-angular-uikit';
import { Observable } from 'rxjs';
import { AuthService } from '../../core/auth.service';
import { CollectionApi } from '../../core/collection-api';
import { formatDate, formatEuro, today } from '../../core/format';
import { shrinkImage } from '../../core/image';
import { BUILD_STATES, CONDITIONS, KINDS } from '../../core/kinds';
import { errorMessage } from '../../core/latest';
import { Item, toInput } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { Cover } from '../../shared/cover';
import { CoverPicker, coverQuery } from '../../shared/cover-picker';
import { LoanDialog } from '../../shared/loan-dialog';

interface Fact {
  readonly label: string;
  readonly value: string;
}

@Component({
  selector: 'app-item',
  imports: [RouterLink, UiAlert, UiBadge, UiButton, UiDialog, UiIconButton, UiSelect, Cover, CoverPicker, LoanDialog],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './item.html',
  styleUrl: './item.scss',
})
export class ItemPage {
  private readonly api = inject(CollectionApi);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);
  protected readonly auth = inject(AuthService);

  readonly id = input.required<string>();

  protected readonly resource = httpResource<Item>(() => `/api/items/${encodeURIComponent(this.id())}`);
  protected readonly item = linkedSignal<Item | null>(() => (this.resource.hasValue() ? this.resource.value() : null));
  protected readonly shown = linkedSignal<string | null>(() => this.item()?.coverId ?? null);
  protected readonly lending = signal(false);
  protected readonly picking = signal(false);
  protected readonly coverQuery = coverQuery;
  protected readonly confirming = signal(false);
  protected readonly pending = signal(false);

  protected readonly message = errorMessage;
  protected readonly date = formatDate;
  protected readonly buildOptions = [{ value: '', label: 'Non précisé' }, ...BUILD_STATES.map((s) => ({ value: s as string, label: s as string }))];
  protected readonly info = computed(() => KINDS[this.item()?.kind ?? 'book']);
  protected readonly past = computed(() => this.item()?.loans.filter((l) => l.returnedOn !== null) ?? []);

  /** Uniquement ce qui est renseigné. */
  protected readonly facts = computed<Fact[]>(() => {
    const item = this.item();
    if (!item) return [];
    const info = KINDS[item.kind];
    const rows: [string, string | number | null | undefined][] = [
      [info.creators, item.creators],
      [info.publisher, item.publisher],
      ['Année', item.year],
      [info.reference ?? 'Référence', item.reference],
      ...info.fields.filter((f) => f.key !== 'build').map((f): [string, string | number | null] => {
        const value = item.details[f.key];
        if (f.type === 'flag') return [f.label, value ? 'Oui' : null];
        return [f.label, value && f.unit ? `${value} ${f.unit}` : typeof value === 'number' ? value.toLocaleString('fr-FR') : ((value as string | null) ?? null)];
      }),
      ['Code-barres', item.barcode],
    ];
    return clean(rows);
  });
  protected readonly ownership = computed<Fact[]>(() => {
    const item = this.item();
    if (!item) return [];
    return clean([
      ['Rangement', item.location ? `${item.location.room}, ${item.location.name}` : null],
      ['État', CONDITIONS.find((c) => c.value === item.condition)?.label],
      ['Exemplaires', item.quantity > 1 ? item.quantity : null],
      ['Prix d’achat', item.price === null ? null : formatEuro(item.price)],
      ['Valeur estimée', item.value === null ? null : formatEuro(item.value)],
      ['Acheté le', item.purchasedOn ? formatDate(item.purchasedOn) : null],
    ]);
  });

  protected run(action: Observable<Item>, success: string): void {
    this.pending.set(true);
    action.subscribe({
      next: (item) => {
        this.pending.set(false);
        this.item.set(item);
        this.notifier.success(success);
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }

  protected lent(item: Item | null): void {
    this.lending.set(false);
    if (!item) return;
    this.item.set(item);
    this.notifier.success('Prêt enregistré.');
  }

  protected giveBack(loanId: string): void {
    this.run(this.api.giveBack(loanId), 'Retour enregistré.');
  }

  protected acquire(item: Item): void {
    this.run(this.api.save(item.id, toInput(item, { status: 'owned', purchasedOn: item.purchasedOn ?? today() })), 'Ajouté à la collection.');
  }

  protected build(item: Item, state: string): void {
    if (state === (item.build ?? '')) return;
    this.run(this.api.save(item.id, toInput(item, { details: { ...item.details, build: state } })), 'Construction mise à jour.');
  }

  protected async addPhoto(item: Item, event: Event): Promise<void> {
    const field = event.target as HTMLInputElement;
    const file = field.files?.[0];
    field.value = '';
    if (!file) return;
    try {
      this.run(this.api.uploadPhoto(item.id, await shrinkImage(file)), 'Photo ajoutée.');
    } catch {
      this.notifier.fail('Cette image est illisible. Essayez en JPEG ou PNG.');
    }
  }

  protected useCover(item: Item, url: string): void {
    this.picking.set(false);
    this.run(this.api.downloadCover(item.id, url), 'Couverture ajoutée.');
  }

  protected makeCover(photoId: string): void {
    this.run(this.api.makeCover(photoId), 'Couverture changée.');
  }

  protected removePhoto(photoId: string): void {
    this.run(this.api.removePhoto(photoId), 'Photo supprimée.');
  }

  protected remove(item: Item): void {
    this.pending.set(true);
    this.api.remove(item.id).subscribe({
      next: () => {
        this.notifier.success(`« ${item.title} » supprimé.`);
        void this.router.navigate([item.status === 'wished' ? '/souhaits' : '/collection']);
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }
}

function clean(rows: [string, string | number | null | undefined][]): Fact[] {
  return rows.filter(([, v]) => v !== null && v !== undefined && v !== '').map(([label, value]) => ({ label, value: String(value) }));
}
