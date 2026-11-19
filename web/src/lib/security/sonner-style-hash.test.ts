import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import { createRequire } from "node:module";

import { describe, expect, it } from "vitest";

import { SONNER_STYLE_HASH } from "./csp";

/**
 * Sonner injecte sa feuille de style dans un <style> créé en JavaScript (sans nonce).
 * La CSP l'autorise par empreinte exacte. Si une mise à jour de Sonner change ce CSS,
 * ce test échoue : mettre à jour SONNER_STYLE_HASH avec la valeur affichée.
 */
describe("empreinte CSP du style de Sonner", () => {
  it("correspond au CSS de la version installée", () => {
    const require = createRequire(import.meta.url);
    const source = readFileSync(require.resolve("sonner").replace(/index\.js$/, "index.mjs"), "utf8");
    const match = source.match(/__insertCSS\(("(?:[^"\\]|\\.)*")\)/);

    expect(match, "appel __insertCSS introuvable dans sonner").not.toBeNull();

    const css = JSON.parse(match![1]!) as string;
    const hash = `sha256-${createHash("sha256").update(css, "utf8").digest("base64")}`;

    expect(SONNER_STYLE_HASH).toBe(hash);
  });
});
