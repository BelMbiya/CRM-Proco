import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { loadPdfLogo, resetPdfLogoCache } from "./logo";

const png = new Uint8Array([0x89, 0x50, 0x4e, 0x47]);
const drawn = { fillRect: vi.fn(), drawImage: vi.fn(), fillStyle: "" };

describe("chargement du logo pour les PDF", () => {
  beforeEach(() => {
    resetPdfLogoCache();
    vi.stubGlobal("createImageBitmap", vi.fn().mockResolvedValue({ width: 120, height: 40, close: vi.fn() }));
    vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue(drawn as never);
    vi.spyOn(HTMLCanvasElement.prototype, "toDataURL").mockReturnValue("data:image/jpeg;base64,AAAA");
  });
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it("PNG ou WebP : converti en JPEG sur fond blanc, chargé une seule fois", async () => {
    const fetch = vi.fn().mockResolvedValue(new Response(png, { headers: { "Content-Type": "image/png" } }));
    vi.stubGlobal("fetch", fetch);

    const logo = await loadPdfLogo();
    await loadPdfLogo();

    expect(logo).toEqual({ kind: "image", data: "data:image/jpeg;base64,AAAA" });
    expect(drawn.fillStyle).toBe("#ffffff");
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it("SVG : texte transmis tel quel (pdfmake le dessine en vectoriel)", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue(new Response("<svg/>", { headers: { "Content-Type": "image/svg+xml" } })),
    );
    expect(await loadPdfLogo()).toEqual({ kind: "svg", data: "<svg/>" });
  });

  it("pas de logo, type inattendu ou réseau coupé : le PDF se fait quand même, sans logo", async () => {
    for (const response of [
      Promise.resolve(new Response(null, { status: 404 })),
      Promise.resolve(new Response("<html>", { headers: { "Content-Type": "text/html" } })),
      Promise.reject(new TypeError("réseau")),
    ]) {
      resetPdfLogoCache();
      vi.stubGlobal("fetch", vi.fn().mockReturnValue(response));
      expect(await loadPdfLogo()).toBeNull();
    }
  });
});
