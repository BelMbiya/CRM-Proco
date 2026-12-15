import { afterEach, describe, expect, it, vi } from "vitest";

/** env.ts lit process.env au chargement : chaque cas recharge le module avec ses variables. */
async function loadEnv(vars: Record<string, string | undefined>) {
  vi.resetModules();
  for (const [name, value] of Object.entries(vars)) vi.stubEnv(name, value);
  return import("@/lib/env");
}

afterEach(() => {
  vi.unstubAllEnvs();
});

describe("Mode même origine (une seule adresse, sans nom de domaine)", () => {
  it("API_URL vide : le navigateur appelle /v1… sur l'adresse de la page, quelle qu'elle soit", async () => {
    const env = await loadEnv({ NEXT_PUBLIC_API_URL: "same-origin", API_INTERNAL_URL: "http://127.0.0.1" });

    expect(env.API_URL).toBe("");
    expect(`${env.API_URL}/v1/auth/me`).toBe("/v1/auth/me");
    expect(env.API_ORIGIN).toBeNull();
  });

  it("le serveur Next garde une adresse absolue (API_INTERNAL_URL)", async () => {
    const env = await loadEnv({ NEXT_PUBLIC_API_URL: "same-origin", API_INTERNAL_URL: "http://127.0.0.1/" });

    expect(env.API_INTERNAL_URL).toBe("http://127.0.0.1");
  });

  it("sans API_INTERNAL_URL, le serveur retombe sur l'API locale plutôt que sur une URL relative inutilisable", async () => {
    const env = await loadEnv({ NEXT_PUBLIC_API_URL: "same-origin", API_INTERNAL_URL: undefined });

    expect(env.API_INTERNAL_URL).toBe("http://localhost:8000");
  });

  it("temps réel : hôte, port et schéma pris sur la page (WebSocket couvert par 'self' dans la CSP)", async () => {
    const env = await loadEnv({
      NEXT_PUBLIC_API_URL: "same-origin",
      NEXT_PUBLIC_REVERB_APP_KEY: "cle-publique",
      NEXT_PUBLIC_REVERB_HOST: "same-origin",
    });

    expect(env.REALTIME).toEqual({ key: "cle-publique", host: null, port: null, scheme: null });
    expect(env.realtimeOrigin()).toBeNull();
  });

  it("résolution côté navigateur à partir de l'adresse de la page", async () => {
    const env = await loadEnv({});
    const sameOrigin = { key: "k", host: null, port: null, scheme: null } as const;

    expect(env.resolveRealtimeTarget(sameOrigin, new URL("http://192.168.1.20/connexion"))).toEqual({
      host: "192.168.1.20",
      port: 80,
      tls: false,
    });
    expect(env.resolveRealtimeTarget(sameOrigin, new URL("https://crm.interne:8443/"))).toEqual({
      host: "crm.interne",
      port: 8443,
      tls: true,
    });
  });
});

describe("Mode origine explicite (inchangé)", () => {
  it("API absolue, origine exposée à la CSP", async () => {
    const env = await loadEnv({ NEXT_PUBLIC_API_URL: "https://api.crm.test/", API_INTERNAL_URL: undefined });

    expect(env.API_URL).toBe("https://api.crm.test");
    expect(env.API_ORIGIN).toBe("https://api.crm.test");
    expect(env.API_INTERNAL_URL).toBe("https://api.crm.test");
  });

  it("temps réel configuré : origine ws(s) explicite, cible fixe", async () => {
    const env = await loadEnv({
      NEXT_PUBLIC_REVERB_APP_KEY: "k",
      NEXT_PUBLIC_REVERB_HOST: "ws.crm.test",
      NEXT_PUBLIC_REVERB_PORT: "443",
      NEXT_PUBLIC_REVERB_SCHEME: "https",
    });

    expect(env.realtimeOrigin()).toBe("wss://ws.crm.test:443");
    expect(env.resolveRealtimeTarget(env.REALTIME!, new URL("http://ailleurs/"))).toEqual({
      host: "ws.crm.test",
      port: 443,
      tls: true,
    });
  });
});
