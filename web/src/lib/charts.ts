/**
 * Maximum « rond » d'un axe (1, 2, 5 × 10ⁿ) : graduations lisibles, barres jamais collées au bord.
 */
export function niceMax(value: number): number {
  if (value <= 0) return 1;

  const magnitude = 10 ** Math.floor(Math.log10(value));
  const step = [1, 2, 5, 10].find((m) => m * magnitude >= value) ?? 10;

  return step * magnitude;
}
