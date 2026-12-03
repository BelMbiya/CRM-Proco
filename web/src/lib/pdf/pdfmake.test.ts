import { describe, expect, it } from "vitest";

import { resolvePdfMake } from "./pdfmake";

/**
 * pdfmake 0.3 exporte une INSTANCE (`module.exports = new pdfmake()`) dont les méthodes sont sur
 * le prototype. Selon le bundler, `import * as` donne soit l'instance (Vitest), soit un espace de
 * noms qui ne copie que les propriétés propres — sans `createPdf` (Turbopack) : le worker plantait.
 */
class FakePdfMake {
  createPdf() {
    return "pdf";
  }
  addVirtualFileSystem() {
    return "vfs";
  }
}

describe("résolution de pdfmake quel que soit le bundler", () => {
  const instance = new FakePdfMake();

  it("espace de noms façon Turbopack : seules les propriétés propres + default → l'instance", () => {
    const namespace = { default: instance, ...instance };

    expect(resolvePdfMake(namespace)).toBe(instance);
  });

  it("instance directe (interop Vitest / Node) → elle-même", () => {
    expect(resolvePdfMake(instance)).toBe(instance);
  });

  it("module inattendu : erreur explicite, jamais un « undefined is not a function » muet", () => {
    expect(() => resolvePdfMake({})).toThrow(/pdfmake introuvable/);
  });
});

describe("message d'échec d'un PDF", () => {
  it("donne la cause réelle : détail de l'API, puis message de l'erreur, puis texte de repli", async () => {
    const { pdfErrorMessage } = await import("./pdfmake");

    expect(pdfErrorMessage({ detail: "Appel introuvable." })).toBe("Appel introuvable.");
    expect(pdfErrorMessage(new Error("Le générateur de PDF n'a pas pu démarrer."))).toBe(
      "Le générateur de PDF n'a pas pu démarrer.",
    );
    expect(pdfErrorMessage("??")).toBe("Génération du PDF impossible.");
  });
});
