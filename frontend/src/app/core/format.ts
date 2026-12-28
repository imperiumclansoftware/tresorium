import { ItemSummary } from './models';

const date = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const euro = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

/** « 4 janv. 2026 » */
export const formatDate = (iso: string): string => date.format(new Date(iso + 'T00:00:00Z'));
export const formatEuro = (value: number): string => euro.format(value);
export const plural = (n: number, one: string, many = one + 's'): string => `${n.toLocaleString('fr-FR')} ${n > 1 ? many : one}`;

/** Date du jour, dans le fuseau de l'appareil. */
export function today(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

/** « 12,50 » ou « 12.50 » → 12.5 ; vide ou illisible → null. */
export function parseNumber(raw: string): number | null {
  const text = raw.replace(/[\s\u00a0\u202f€]/g, '').replace(',', '.');
  const value = Number(text);
  return text === '' || !Number.isFinite(value) ? null : value;
}

/** Deuxième ligne d'une vignette : « Thorgal, tome 3 », « Set 75192 », sinon l'auteur. */
export function subtitle(item: Pick<ItemSummary, 'kind' | 'title' | 'seriesName' | 'volume' | 'reference' | 'creators'>): string {
  if (item.volume !== null) return item.seriesName && item.seriesName !== item.title ? `${item.seriesName}, tome ${item.volume}` : `Tome ${item.volume}`;
  if (item.kind === 'lego' && item.reference) return `Set ${item.reference}`;
  return item.creators;
}
