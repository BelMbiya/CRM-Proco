/**
 * Thème de l'interface. Préférence stockée dans un cookie (et non localStorage) pour que le
 * serveur pose la bonne classe sur <html> dès le premier octet : aucun flash, aucun script inline.
 */
export const THEMES = ["light", "dark", "system"] as const;
export type Theme = (typeof THEMES)[number];

export const THEME_COOKIE = "crm-theme";

export function parseTheme(value: string | null | undefined): Theme {
  return THEMES.includes(value as Theme) ? (value as Theme) : "system";
}

/** Classe à poser sur <html> : rien pour « system » (le CSS suit alors le système). */
export function themeClass(theme: Theme): string | undefined {
  return theme === "system" ? undefined : theme;
}

export const THEME_LABELS: Record<Theme, string> = {
  light: "Clair",
  dark: "Sombre",
  system: "Système",
};
