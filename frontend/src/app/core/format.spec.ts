import { parseNumber, plural, subtitle } from './format';

describe('format', () => {
  it('lit les montants à la française', () => {
    expect(parseNumber('1 249,90 €')).toBe(1249.9);
    expect(parseNumber('12.5')).toBe(12.5);
    expect(parseNumber('0')).toBe(0);
    expect(parseNumber(' ')).toBeNull();
    expect(parseNumber('gratuit')).toBeNull();
  });

  it('accorde le pluriel', () => {
    expect(plural(1, 'objet')).toBe('1 objet');
    expect(plural(2, 'objet')).toBe('2 objets');
  });

  it('décrit un objet en une ligne', () => {
    const base = { title: 'Le Mal bleu', seriesName: 'Thorgal', volume: 25, reference: '', creators: 'Rosinski' };
    expect(subtitle({ kind: 'comic', ...base })).toBe('Thorgal, tome 25');
    expect(subtitle({ kind: 'comic', ...base, title: 'Thorgal' })).toBe('Tome 25');
    expect(subtitle({ kind: 'lego', ...base, volume: null, reference: '75192' })).toBe('Set 75192');
    expect(subtitle({ kind: 'book', ...base, volume: null })).toBe('Rosinski');
  });
});
