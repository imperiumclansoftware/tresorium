/** [1, 2, 3, 7] → « 1 à 3, 7 ». */
export function ranges(numbers: readonly number[]): string {
  const groups: [number, number][] = [];
  for (const n of numbers) {
    const last = groups.at(-1);
    if (last && n === last[1] + 1) last[1] = n;
    else groups.push([n, n]);
  }
  return groups.map(([a, b]) => (a === b ? `${a}` : b === a + 1 ? `${a}, ${b}` : `${a} à ${b}`)).join(', ');
}
