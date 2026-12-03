import { afterEach, describe, expect, it, vi } from "vitest";

import { DRAFT_MAX_LENGTH, DRAFT_TTL_MS, clearAllDrafts, clearDraft, readDraft, writeDraft } from "./drafts";

afterEach(() => localStorage.clear());

describe("brouillons locaux", () => {
  it("écrit, relit et efface un brouillon sous le préfixe dédié", () => {
    writeDraft("comment:01J", "Bonjour");
    expect(readDraft("comment:01J")).toBe("Bonjour");
    expect(localStorage.getItem("crm:draft:comment:01J")).not.toBeNull();

    clearDraft("comment:01J");
    expect(readDraft("comment:01J")).toBeNull();
  });

  it("un texte vide ou fait d'espaces supprime le brouillon au lieu de l'enregistrer", () => {
    writeDraft("comment:01J", "Bonjour");
    writeDraft("comment:01J", "   ");
    expect(localStorage.getItem("crm:draft:comment:01J")).toBeNull();
  });

  it("un brouillon expiré est ignoré et purgé", () => {
    writeDraft("comment:01J", "Ancien", 0);
    expect(readDraft("comment:01J", DRAFT_TTL_MS + 1)).toBeNull();
    expect(localStorage.getItem("crm:draft:comment:01J")).toBeNull();
  });

  it("tronque un texte trop long (pas de saturation du stockage)", () => {
    writeDraft("comment:01J", "x".repeat(DRAFT_MAX_LENGTH + 50));
    expect(readDraft("comment:01J")).toHaveLength(DRAFT_MAX_LENGTH);
  });

  it("🛡️ efface tous les brouillons à la déconnexion, sans toucher aux autres clés", () => {
    writeDraft("comment:01J", "A");
    writeDraft("ticket-new:01K:description", "B");
    localStorage.setItem("crm:theme", "dark");

    clearAllDrafts();

    expect(readDraft("comment:01J")).toBeNull();
    expect(readDraft("ticket-new:01K:description")).toBeNull();
    expect(localStorage.getItem("crm:theme")).toBe("dark");
  });

  it("🛡️ une valeur stockée corrompue ou falsifiée est ignorée", () => {
    localStorage.setItem("crm:draft:comment:01J", "{pas du json");
    expect(readDraft("comment:01J")).toBeNull();

    localStorage.setItem("crm:draft:comment:01J", JSON.stringify({ v: 42, at: Date.now() }));
    expect(readDraft("comment:01J")).toBeNull();
  });

  it("🛡️ un stockage indisponible (navigation privée, quota) ne casse jamais la saisie", () => {
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
      throw new DOMException("quota", "QuotaExceededError");
    });
    vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => {
      throw new DOMException("denied", "SecurityError");
    });

    expect(() => writeDraft("comment:01J", "Bonjour")).not.toThrow();
    expect(readDraft("comment:01J")).toBeNull();
    expect(() => clearAllDrafts()).not.toThrow();
  });
});
