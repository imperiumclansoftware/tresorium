import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, effect, inject, input, linkedSignal, signal, untracked } from '@angular/core';
import { toObservable, toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, FormControl, FormRecord, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiCheckbox, UiIcon, UiSelect, UiTextField, UiTextarea } from 'ic-angular-uikit';
import { Observable, catchError, debounceTime, distinctUntilChanged, map, merge, of, startWith, switchMap } from 'rxjs';
import { CollectionApi } from '../../core/collection-api';
import { parseNumber, subtitle } from '../../core/format';
import { CONDITIONS, KINDS, KIND_KEYS, Kind, isKind } from '../../core/kinds';
import { Item, ItemInput, ItemSummary, Place, Status, Suggestion } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { Cover } from '../../shared/cover';
import { CoverPicker, coverQuery } from '../../shared/cover-picker';

/** Ajout et modification. À l'ajout : famille, recherche en ligne facultative, puis la fiche. */
@Component({
  selector: 'app-item-form',
  imports: [ReactiveFormsModule, RouterLink, UiAlert, UiButton, UiCheckbox, UiIcon, UiSelect, UiTextField, UiTextarea, Cover, CoverPicker],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './item-form.html',
  styleUrl: './item-form.scss',
})
export class ItemFormPage {
  private readonly api = inject(CollectionApi);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);
  private readonly fb = inject(FormBuilder).nonNullable;

  /** Présent en modification. */
  readonly id = input<string>();
  readonly souhait = input<string>();
  readonly famille = input<string>();

  protected readonly existing = httpResource<Item>(() => (this.id() ? `/api/items/${encodeURIComponent(this.id() ?? '')}` : undefined));
  private readonly places = httpResource<{ items: Place[] }>(() => '/api/locations');

  protected readonly kinds = KIND_KEYS.map((key) => ({ key, ...KINDS[key] }));
  protected readonly kind = linkedSignal<Kind | null>(() => {
    const wanted = this.famille();
    return isKind(wanted) ? wanted : null;
  });
  protected readonly info = computed(() => KINDS[this.kind() ?? 'book']);
  protected readonly title = computed(() => (this.id() ? 'Modifier la fiche' : this.souhait() ? 'Ajouter un souhait' : 'Ajouter un objet'));
  protected readonly searchable = computed(() => !this.id() && this.kind() !== null && this.kind() !== 'statue');

  protected readonly conditions = [{ value: '', label: 'Non précisé' }, ...CONDITIONS.map((c) => ({ value: c.value as string, label: c.label as string }))];
  protected readonly statuses = [{ value: 'owned', label: 'Dans la collection' }, { value: 'wished', label: 'Souhaité' }];
  protected readonly placeOptions = computed(() => [
    { value: '', label: 'Aucun' },
    ...(this.places.hasValue() ? this.places.value().items.map((p) => ({ value: p.id, label: p.name, group: p.room })) : []),
  ]);

  protected readonly query = signal('');
  protected readonly searching = signal(false);
  protected readonly results = signal<readonly Suggestion[] | null>(null);
  protected readonly unavailable = signal<readonly string[]>([]);
  protected readonly coverUrl = signal<string | null>(null);
  protected readonly picking = signal(false);
  protected readonly coverTitle = signal('');
  protected readonly pending = signal(false);
  protected readonly subtitle = subtitle;

  protected readonly form = this.fb.group({
    title: ['', [Validators.required, Validators.maxLength(300)]],
    status: ['owned' as Status],
    seriesName: ['', Validators.maxLength(200)],
    volume: ['', Validators.pattern(/^\s*\d{0,4}\s*$/)],
    creators: ['', Validators.maxLength(300)],
    publisher: ['', Validators.maxLength(150)],
    year: ['', Validators.pattern(/^\s*(\d{4})?\s*$/)],
    barcode: ['', Validators.maxLength(30)],
    reference: ['', Validators.maxLength(60)],
    description: ['', Validators.maxLength(5000)],
    condition: '',
    quantity: ['1', Validators.pattern(/^\s*[1-9]\d{0,2}\s*$/)],
    locationId: '',
    price: ['', Validators.pattern(/^[\d\s.,€]*$/)],
    value: ['', Validators.pattern(/^[\d\s.,€]*$/)],
    purchasedOn: '',
    notes: ['', Validators.maxLength(5000)],
  });
  /** Champs propres à la famille, reconstruits quand elle change. */
  protected details = new FormRecord<FormControl<string | boolean>>({});

  /** Objets déjà connus qui ressemblent à la saisie. */
  protected readonly duplicates = toSignal(
    merge(this.form.valueChanges, toObservable(this.kind)).pipe(
      debounceTime(400),
      map(() => ({ kind: this.kind(), title: this.form.controls.title.value.trim(), volume: parseNumber(this.form.controls.volume.value), barcode: this.form.controls.barcode.value.trim(), reference: this.form.controls.reference.value.trim() })),
      distinctUntilChanged((a, b) => JSON.stringify(a) === JSON.stringify(b)),
      switchMap((v): Observable<readonly ItemSummary[]> => (v.kind && (v.title || v.barcode || v.reference) ? this.api.duplicates({ ...v, kind: v.kind }).pipe(map((r) => r.items), catchError(() => of([]))) : of([]))),
      startWith<readonly ItemSummary[]>([]),
    ),
    { requireSync: true },
  );
  protected readonly others = computed(() => this.duplicates().filter((d) => d.id !== this.id()));

  constructor() {
    const draft = this.api.draft();
    this.api.draft.set(null);
    effect(() => {
      const kind = this.kind();
      untracked(() => this.buildDetails(kind));
    });
    effect(() => {
      if (!this.existing.hasValue()) return;
      const item = this.existing.value();
      untracked(() => this.fill(item));
    });
    effect(() => {
      if (this.souhait()) untracked(() => this.form.controls.status.setValue('wished'));
    });
    if (draft) {
      // Après la lecture des paramètres d'adresse, qui remettrait la famille à zéro.
      queueMicrotask(() => this.use(draft));
    }
  }

  private readonly choiceCache = new Map<readonly string[], { value: string; label: string }[]>();
  protected choices(values: readonly string[]): { value: string; label: string }[] {
    let options = this.choiceCache.get(values);
    if (!options) {
      options = [{ value: '', label: 'Non précisé' }, ...values.map((v) => ({ value: v, label: v }))];
      this.choiceCache.set(values, options);
    }
    return options;
  }

  protected choose(kind: Kind): void {
    this.kind.set(kind);
    this.results.set(null);
  }

  protected search(): void {
    const q = this.query().trim();
    if (q.length < 2) return;
    this.searching.set(true);
    this.api.lookup(q, this.kind()).subscribe({
      next: (r) => {
        this.searching.set(false);
        this.results.set(r.items);
        this.unavailable.set(r.unavailable);
        if (r.barcode) this.form.controls.barcode.setValue(r.barcode);
      },
      error: (e: unknown) => {
        this.searching.set(false);
        this.notifier.error(e);
      },
    });
  }

  /** Reprend une fiche en ligne ; ce que la source ignore garde la saisie. */
  protected use(s: Partial<Suggestion>): void {
    if (s.kind && s.kind !== this.kind()) {
      this.kind.set(s.kind);
      this.buildDetails(s.kind);
    }
    const c = this.form.controls;
    for (const key of ['title', 'creators', 'publisher', 'reference', 'seriesName', 'description', 'barcode'] as const) if (s[key]) c[key].setValue(s[key]);
    if (s.year) c.year.setValue(String(s.year));
    if (s.volume !== null && s.volume !== undefined) c.volume.setValue(String(s.volume));
    this.fillDetails(s.details ?? {});
    this.coverUrl.set(s.coverUrl ?? null);
    this.results.set(null);
    // Les fiches de la BnF n'ont pas d'image : on propose tout de suite des couvertures.
    if (s.coverUrl || !s.title) this.picking.set(false);
    else this.pickCover();
  }

  protected pickCover(): void {
    const { title, seriesName, volume, reference } = this.form.getRawValue();
    this.coverTitle.set(coverQuery({ kind: this.kind() ?? 'book', title, seriesName, volume: parseNumber(volume), reference }));
    this.picking.set(true);
  }

  protected save(again: boolean): void {
    this.form.markAllAsTouched();
    const kind = this.kind();
    if (!kind || this.form.invalid) {
      this.notifier.fail('Vérifiez les champs signalés.');
      return;
    }
    this.pending.set(true);
    const cover = this.coverUrl();
    this.api
      .save(this.id() ?? null, this.payload(kind))
      .pipe(
        // La fiche est déjà enregistrée : une couverture introuvable ne doit pas la faire échouer.
        switchMap((item) => (cover ? this.api.downloadCover(item.id, cover).pipe(catchError(() => of(item))) : of(item))),
      )
      .subscribe({
        next: (item) => {
          this.pending.set(false);
          this.notifier.success(cover && !item.coverId ? `« ${item.title} » enregistré, sans la couverture.` : `« ${item.title} » enregistré.`);
          if (again) this.restart();
          else void this.router.navigate(['/objet', item.id], { replaceUrl: true });
        },
        error: (e: unknown) => {
          this.pending.set(false);
          this.notifier.error(e);
        },
      });
  }

  /** Garde la famille, le statut et le rangement : on range souvent plusieurs objets au même endroit. */
  private restart(): void {
    const { status, locationId } = this.form.getRawValue();
    this.form.reset({ status, locationId });
    this.details.reset();
    this.coverUrl.set(null);
    this.picking.set(false);
    this.query.set('');
    this.results.set(null);
    window.scrollTo({ top: 0 });
  }

  private buildDetails(kind: Kind | null): void {
    const record = new FormRecord<FormControl<string | boolean>>({});
    for (const f of kind ? KINDS[kind].fields : []) {
      record.addControl(f.key, new FormControl<string | boolean>(f.type === 'flag' ? false : '', { nonNullable: true, validators: f.type === 'number' ? Validators.pattern(/^\s*[\d\s]*$/) : [] }));
    }
    this.details = record;
  }

  private fillDetails(values: Record<string, unknown>): void {
    for (const [key, control] of Object.entries(this.details.controls)) {
      const value = values[key];
      if (typeof value === 'boolean') control.setValue(value);
      else if ((typeof value === 'string' && value !== '') || typeof value === 'number') control.setValue(String(value));
    }
  }

  private fill(item: Item): void {
    this.kind.set(item.kind);
    this.buildDetails(item.kind);
    const text = (n: number | null) => (n === null ? '' : String(n).replace('.', ','));
    this.form.reset({
      title: item.title, status: item.status, seriesName: item.seriesName ?? '', volume: text(item.volume), creators: item.creators, publisher: item.publisher, year: text(item.year), barcode: item.barcode ?? '',
      reference: item.reference, description: item.description, condition: item.condition ?? '', quantity: text(item.quantity), locationId: item.location?.id ?? '', price: text(item.price), value: text(item.value),
      purchasedOn: item.purchasedOn ?? '', notes: item.notes,
    });
    this.fillDetails(item.details);
  }

  private payload(kind: Kind): ItemInput {
    const v = this.form.getRawValue();
    const details: ItemInput['details'] = {};
    for (const f of KINDS[kind].fields) {
      const value = this.details.controls[f.key].value;
      details[f.key] = f.type === 'number' ? parseNumber(String(value)) : value;
    }
    return {
      ...v, kind, details, title: v.title.trim(), volume: parseNumber(v.volume), year: parseNumber(v.year), quantity: parseNumber(v.quantity) ?? 1, price: parseNumber(v.price), value: parseNumber(v.value),
      condition: v.condition || null, locationId: v.locationId || null, purchasedOn: v.purchasedOn || null,
    };
  }
}
