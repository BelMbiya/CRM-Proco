import { describe, expect, it } from "vitest";

import { safeImageUrl } from "./safe-image-url";

describe("safeImageUrl — URL d'image venant de l'API (logo de l'instance)", () => {
  it.each([
    "https://api.crm.test/images/branding/logo.png",
    "http://192.168.1.20/images/branding/logo.png",
    "/images/branding/logo.png",
  ])("accepte %s (absolue http(s) ou relative à la page)", (url) => {
    expect(safeImageUrl(url)).toBe(url);
  });

  it.each([
    ["protocole relatif (autre hôte)", "//attaquant.example/x.png"],
    ["barre oblique inversée (normalisée en //)", "/\\attaquant.example/x.png"],
    ["javascript:", "javascript:alert(1)"],
    ["data:", "data:image/svg+xml,<svg onload=alert(1)>"],
    ["chemin relatif sans racine", "images/logo.png"],
    ["chaîne vide", ""],
  ])("🛡️ refuse %s", (_label, url) => {
    expect(safeImageUrl(url)).toBeNull();
  });

  it("🛡️ refuse ce qui n'est pas une chaîne", () => {
    expect(safeImageUrl(null)).toBeNull();
    expect(safeImageUrl(42)).toBeNull();
  });
});
