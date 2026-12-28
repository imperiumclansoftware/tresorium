import { ranges } from './ranges';

describe('ranges', () => {
  it('regroupe les numéros qui se suivent', () => {
    expect(ranges([1, 2, 3, 7])).toBe('1 à 3, 7');
    expect(ranges([4, 5])).toBe('4, 5');
    expect(ranges([])).toBe('');
  });
});
