/**
 * pdfmake 0.3 exporte une INSTANCE (`module.exports = new pdfmake()`) dont `createPdf` et
 * `addVirtualFileSystem` sont des méthodes du prototype. Un `import * as` donne, selon le
 * bundler, l'instance elle-même (Vitest) ou un espace de noms qui ne recopie que les propriétés
 * propres, sans ces méthodes (Turbopack) : on prend alors l'export par défaut.
 */
export type PdfMakeLike = {
  createPdf: (...args: never[]) => unknown;
  addVirtualFileSystem: (...args: never[]) => unknown;
};

function isPdfMake(value: unknown): value is PdfMakeLike {
  return (
    typeof value === "object" &&
    value !== null &&
    typeof (value as Partial<PdfMakeLike>).createPdf === "function" &&
    typeof (value as Partial<PdfMakeLike>).addVirtualFileSystem === "function"
  );
}

export function resolvePdfMake<T>(module: unknown): T {
  const candidate = isPdfMake(module) ? module : (module as { default?: unknown } | null)?.default;
  if (!isPdfMake(candidate)) {
    throw new Error("pdfmake introuvable : le générateur de PDF n'a pas pu être chargé.");
  }
  return candidate as T;
}

/** Même difficulté pour les polices (`module.exports = vfs`) : objet direct ou export par défaut. */
export function resolveVfs(module: unknown): Record<string, string> {
  const value = module as { default?: unknown } | null;
  const vfs = value && typeof value === "object" && "default" in value && value.default ? value.default : value;
  if (!vfs || typeof vfs !== "object") throw new Error("Polices du PDF introuvables.");
  return vfs as Record<string, string>;
}

/** Message d'échec d'une génération de PDF : la cause réelle (API ou générateur), jamais un texte muet. */
export function pdfErrorMessage(cause: unknown): string {
  if (cause && typeof cause === "object" && "detail" in cause && typeof cause.detail === "string" && cause.detail) {
    return cause.detail;
  }
  if (cause instanceof Error && cause.message) return cause.message;
  return "Génération du PDF impossible.";
}

/**
 * Document envoyé au worker : UNIQUEMENT des données (postMessage refuse les fonctions,
 * DataCloneError). Le pied de page numéroté est décrit par un texte et reconstruit dans le worker.
 */
export type PdfDefinition = import("pdfmake/interfaces").TDocumentDefinitions & { pageFooter?: string };

/** Ajoute le pied de page « texte … page / pages » (côté worker, après réception du document). */
export function withPageFooter(definition: PdfDefinition): import("pdfmake/interfaces").TDocumentDefinitions {
  const { pageFooter, ...document } = definition;
  if (!pageFooter) return document;

  return {
    ...document,
    footer: (page: number, pages: number) => ({
      columns: [
        { text: pageFooter, style: "muted", width: "*" },
        { text: `${page} / ${pages}`, style: "muted", alignment: "right", width: "auto" },
      ],
      margin: [40, 10, 40, 0],
    }),
  };
}
