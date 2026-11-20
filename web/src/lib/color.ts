/**
 * Contraste WCAG 2.x entre deux couleurs hexadécimales (#RRGGBB). Même calcul que l'API
 * (App\Rules\ContrastsWithWhiteText) : l'écran annonce le verdict avant l'envoi.
 */
const HEX = /^#([0-9a-f]{6})$/i;

export const AA_NORMAL_TEXT = 4.5;

export function isHexColor(value: string): boolean {
  return HEX.test(value);
}

function channel(value: number): number {
  const c = value / 255;

  return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
}

export function relativeLuminance(hex: string): number {
  const match = HEX.exec(hex);
  if (!match?.[1]) throw new Error(`Couleur invalide : ${hex}`);

  const value = Number.parseInt(match[1], 16);
  const [r, g, b] = [(value >> 16) & 0xff, (value >> 8) & 0xff, value & 0xff] as const;

  return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

export function contrastRatio(foreground: string, background: string): number {
  const [light, dark] = [relativeLuminance(foreground), relativeLuminance(background)].sort((a, b) => b - a) as [
    number,
    number,
  ];

  return (light + 0.05) / (dark + 0.05);
}
