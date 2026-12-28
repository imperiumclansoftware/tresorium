import { Kind } from './kinds';

/** Types échangés avec l'API (mêmes noms que les DTO Symfony). Dates au format AAAA-MM-JJ, montants en euros, inconnu = null. */
export type Role = 'reader' | 'manager' | 'admin';
export type Status = 'owned' | 'wished';
export type DetailValue = string | number | boolean | null;

export interface Account {
  readonly id: string;
  readonly displayName: string;
  readonly email: string;
  readonly role: Role;
}

export interface Place {
  readonly id: string;
  readonly room: string;
  readonly name: string;
  readonly count?: number;
}

export interface Loan {
  readonly id: string;
  readonly borrower: string;
  readonly lentOn: string;
  readonly dueOn: string | null;
  readonly returnedOn: string | null;
  readonly late: boolean;
}

export interface ItemSummary {
  readonly id: string;
  readonly kind: Kind;
  readonly status: Status;
  readonly title: string;
  readonly seriesId: string | null;
  readonly seriesName: string | null;
  readonly volume: number | null;
  readonly creators: string;
  readonly year: number | null;
  readonly reference: string;
  readonly quantity: number;
  readonly build: string | null;
  readonly coverId: string | null;
  readonly loan: Loan | null;
}

export interface Item extends ItemSummary {
  readonly publisher: string;
  readonly barcode: string | null;
  readonly description: string;
  readonly condition: string | null;
  readonly location: Place | null;
  readonly price: number | null;
  readonly value: number | null;
  readonly purchasedOn: string | null;
  readonly notes: string;
  readonly details: Record<string, DetailValue>;
  readonly photos: readonly string[];
  readonly loans: readonly Loan[];
}

export interface ItemInput {
  kind: Kind;
  status: Status;
  title: string;
  seriesName: string;
  volume: number | null;
  creators: string;
  publisher: string;
  year: number | null;
  barcode: string;
  reference: string;
  description: string;
  condition: string | null;
  quantity: number;
  locationId: string | null;
  price: number | null;
  value: number | null;
  purchasedOn: string | null;
  notes: string;
  details: Record<string, DetailValue>;
}

export interface ItemPage {
  readonly total: number;
  readonly pageSize: number;
  readonly items: readonly ItemSummary[];
}

export interface Suggestion {
  readonly source: string;
  readonly kind: Kind;
  readonly title: string;
  readonly creators: string;
  readonly publisher: string;
  readonly year: number | null;
  readonly barcode: string | null;
  readonly reference: string;
  readonly seriesName: string;
  readonly volume: number | null;
  readonly description: string;
  readonly coverUrl: string | null;
  readonly details: Record<string, DetailValue>;
}

export interface LookupResult {
  readonly barcode: string | null;
  readonly items: readonly Suggestion[];
  /** Sources en panne au moment de la recherche. */
  readonly unavailable: readonly string[];
  readonly asked: readonly string[];
}

export interface CoverResult {
  readonly items: readonly Suggestion[];
  readonly unavailable: readonly string[];
  /** Source qui aurait des images pour cette famille, mais dont la clé manque. */
  readonly missingKey: string | null;
}

export interface Series {
  readonly id: string;
  readonly kind: Kind;
  readonly name: string;
  readonly total: number | null;
  readonly items: number;
  readonly owned: readonly number[];
  readonly wished: readonly number[];
  readonly missing: readonly number[];
  readonly coverId: string | null;
}

export interface Stats {
  readonly kinds: readonly { kind: Kind; count: number; value: number; unpriced: number }[];
  readonly wished: number;
  readonly loans: { open: number; late: number };
  readonly recent: readonly ItemSummary[];
}

/** Renvoie la saisie correspondant à une fiche existante, avec quelques champs remplacés. */
export function toInput(item: Item, changes: Partial<ItemInput> = {}): ItemInput {
  return {
    kind: item.kind, status: item.status, title: item.title, seriesName: item.seriesName ?? '', volume: item.volume, creators: item.creators, publisher: item.publisher, year: item.year,
    barcode: item.barcode ?? '', reference: item.reference, description: item.description, condition: item.condition, quantity: item.quantity, locationId: item.location?.id ?? null,
    price: item.price, value: item.value, purchasedOn: item.purchasedOn, notes: item.notes, details: { ...item.details }, ...changes,
  };
}
