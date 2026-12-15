import { createHash } from "node:crypto";

import { describe, expect, it } from "vitest";

import { EMPTY_STYLE_HASH, buildContentSecurityPolicy } from "./csp";

const directive = (policy: string, name: string) =>
  policy
    .split("; ")
    .find((d) => d.startsWith(`${name} `))
    ?.slice(name.length + 1)
    .split(" ") ?? [];

describe("Content-Security-Policy", () => {
  const production = buildContentSecurityPolicy({ nonce: "abc", apiOrigin: "https://api.crm.proco.com", isDev: false });
  const development = buildContentSecurityPolicy({ nonce: "abc", apiOrigin: "http://localhost:8000", isDev: true });

  it("n'autorise que les scripts portant le nonce de la requête (production)", () => {
    const scripts = directive(production, "script-src");

    expect(scripts).toContain("'nonce-abc'");
    expect(scripts).toContain("'strict-dynamic'");
    expect(scripts).not.toContain("'unsafe-inline'");
    expect(scripts).not.toContain("'unsafe-eval'");
  });

  it("n'autorise aucun <style> inline arbitraire en production", () => {
    expect(directive(production, "style-src-elem")).not.toContain("'unsafe-inline'");
  });

  it("limite le réseau et les images au front et à l'API", () => {
    expect(directive(production, "connect-src")).toEqual(["'self'", "https://api.crm.proco.com"]);
    expect(directive(production, "img-src")).toContain("https://api.crm.proco.com");
  });

  it("interdit la mise en cadre, les plugins et la redirection de formulaires", () => {
    expect(directive(production, "frame-ancestors")).toEqual(["'none'"]);
    expect(directive(production, "object-src")).toEqual(["'none'"]);
    expect(directive(production, "form-action")).toEqual(["'self'"]);
    expect(production).toContain("upgrade-insecure-requests");
  });

  it("assouplit uniquement en développement (eval de React, styles du rechargement à chaud)", () => {
    expect(directive(development, "script-src")).toContain("'unsafe-eval'");
    expect(directive(development, "style-src-elem")).toContain("'unsafe-inline'");
    expect(development).not.toContain("upgrade-insecure-requests");
  });

  it("l'empreinte « feuille vide » correspond bien à une chaîne vide", () => {
    expect(EMPTY_STYLE_HASH).toBe(`sha256-${createHash("sha256").update("").digest("base64")}`);
  });
});

describe("temps réel", () => {
  it("autorise le WebSocket configuré, et lui seul", () => {
    const policy = buildContentSecurityPolicy({
      nonce: "n",
      apiOrigin: "https://api.crm.test",
      isDev: false,
      realtimeOrigin: "wss://ws.crm.test:443",
    });

    expect(policy).toMatch(/connect-src 'self' https:\/\/api\.crm\.test wss:\/\/ws\.crm\.test:443;/);
  });

  it("n'ouvre aucun WebSocket sans configuration", () => {
    expect(buildContentSecurityPolicy({ nonce: "n", apiOrigin: "https://api.crm.test", isDev: false })).not.toMatch(
      /wss?:/,
    );
  });
});

describe("même origine (une seule adresse)", () => {
  it("l'API et son WebSocket sont couverts par 'self' : aucune origine supplémentaire", () => {
    const policy = buildContentSecurityPolicy({ nonce: "n", apiOrigin: null, isDev: true, realtimeOrigin: null });

    expect(directive(policy, "connect-src")).toEqual(["'self'"]);
    expect(directive(policy, "img-src")).toEqual(["'self'", "data:", "blob:"]);
    expect(policy).not.toContain("null");
  });
});
