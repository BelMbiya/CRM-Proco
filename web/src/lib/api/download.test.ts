import { afterEach, describe, expect, it, onTestFinished, vi } from "vitest";

import { downloadFile, filenameFromDisposition } from "./download";
import { isApiError } from "./errors";

describe("nom du fichier reçu", () => {
  it("lit filename* (UTF-8, accents) en priorité, puis filename", () => {
    expect(
      filenameFromDisposition("attachment; filename*=UTF-8''r%C3%A9clamation.pdf; filename=\"reclamation.pdf\""),
    ).toBe("réclamation.pdf");
    expect(filenameFromDisposition('attachment; filename="tickets-2026-11-22.xlsx"')).toBe("tickets-2026-11-22.xlsx");
    expect(filenameFromDisposition(null)).toBeNull();
  });

  it("🛡️ neutralise un nom de fichier piégé (chemin, caractères de contrôle)", () => {
    expect(filenameFromDisposition('attachment; filename="../../etc/passwd"')).toBe("passwd");
    expect(filenameFromDisposition('attachment; filename="a\\b\u0000c.pdf"')).toBe("bc.pdf");
  });
});

describe("téléchargement authentifié", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("envoie les cookies (session reconnue sans Referer) et enregistre le fichier", async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response("xlsx", {
        status: 200,
        headers: { "Content-Disposition": 'attachment; filename="tickets.xlsx"' },
      }),
    );
    vi.stubGlobal("fetch", fetchMock);
    // jsdom ne fournit pas les URL `blob:` : on les simule le temps du test.
    const createObjectURL = vi.fn().mockReturnValue("blob:fichier");
    const original = { create: URL.createObjectURL, revoke: URL.revokeObjectURL };
    URL.createObjectURL = createObjectURL;
    URL.revokeObjectURL = vi.fn();
    const click = vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => undefined);
    onTestFinished(() => {
      URL.createObjectURL = original.create;
      URL.revokeObjectURL = original.revoke;
    });

    await downloadFile("http://api.test/v1/ticket-exports/x/download", "export.xlsx");

    const init = fetchMock.mock.calls[0]?.[1] as RequestInit;
    expect(init.credentials).toBe("include");
    expect(click).toHaveBeenCalledOnce();
    expect(createObjectURL).toHaveBeenCalledOnce();
  });

  it("transforme une erreur de l'API en ApiError exploitable (ex. 410 export expiré)", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue(
        new Response(
          JSON.stringify({
            type: "https://crm.local/problems/export-expired",
            title: "Export expiré.",
            status: 410,
            detail: "Ce lien a expiré : relancez l'export.",
          }),
          {
            status: 410,
            headers: { "Content-Type": "application/problem+json" },
          },
        ),
      ),
    );

    const error = await downloadFile("http://api.test/x", "x").catch((cause: unknown) => cause);

    expect(isApiError(error) && error.status).toBe(410);
    expect(isApiError(error) && error.slug).toBe("export-expired");
  });

  it("une coupure réseau devient une ApiError « réseau »", async () => {
    vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new TypeError("Failed to fetch")));

    const error = await downloadFile("http://api.test/x", "x").catch((cause: unknown) => cause);

    expect(isApiError(error)).toBe(true);
  });
});
