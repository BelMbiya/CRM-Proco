/**
 * Langues proposées aux clients (US-3.9) : paramètre de l'entreprise, servi avec sa marque
 * (`/v1/branding`). Module pur, utilisable côté serveur (lecture de la marque) comme côté client.
 */
export type Language = { code: string; label: string };

/** Valeur par défaut de l'API (Proco&Cie) : sert si la marque est momentanément illisible. */
export const DEFAULT_LANGUAGES: readonly Language[] = [
  { code: "fr", label: "Français" },
  { code: "ln", label: "Lingala" },
  { code: "sw", label: "Swahili" },
];

const CODE = /^[a-z]{2,3}$/;

/** Défense en profondeur : seules des entrées bien formées et uniques sont gardées. */
export function sanitizeLanguages(value: unknown): Language[] {
  if (!Array.isArray(value)) return [...DEFAULT_LANGUAGES];

  const seen = new Set<string>();
  const languages: Language[] = [];
  for (const item of value as unknown[]) {
    if (typeof item !== "object" || item === null) continue;
    const { code, label } = item as { code?: unknown; label?: unknown };
    if (typeof code !== "string" || !CODE.test(code) || seen.has(code)) continue;
    if (typeof label !== "string" || label.trim() === "") continue;
    seen.add(code);
    languages.push({ code, label: label.trim() });
  }

  return languages.length > 0 ? languages : [...DEFAULT_LANGUAGES];
}

/** Libellé d'un code (le code lui-même si la langue a été retirée de la liste depuis). */
export function languageLabel(languages: readonly Language[], code: string | null | undefined): string | null {
  if (!code) return null;
  return languages.find((language) => language.code === code)?.label ?? code;
}

const fold = (text: string) =>
  text
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")
    .trim()
    .toLocaleLowerCase("fr");

/**
 * Langue correspondant au libellé d'un choix (« Français », « francais », « FR ») : le concepteur
 * lie une question existante à la fiche sans rien ressaisir.
 */
export function matchLanguage(languages: readonly Language[], text: string): string | null {
  const wanted = fold(text);
  if (wanted === "") return null;

  return languages.find((language) => fold(language.label) === wanted || language.code === wanted)?.code ?? null;
}

/** Contrôle d'une liste éditée (mêmes règles que l'API) : message à afficher, ou null si valide. */
export function languagesProblem(languages: readonly Language[]): string | null {
  if (languages.length === 0) return "Gardez au moins une langue.";
  if (languages.length > 20) return "20 langues au plus.";

  const seen = new Set<string>();
  for (const { code, label } of languages) {
    if (!CODE.test(code)) return `Code « ${code || "vide"} » : 2 ou 3 lettres minuscules (ex. fr, ln, kg).`;
    if (label.trim() === "" || label.trim().length > 40) return `Libellé de « ${code} » : 1 à 40 caractères.`;
    if (seen.has(code)) return `La langue « ${code} » apparaît deux fois.`;
    seen.add(code);
  }

  return null;
}
