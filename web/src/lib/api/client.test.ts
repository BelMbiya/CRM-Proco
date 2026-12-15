import { beforeEach, describe, expect, it, vi } from "vitest";

import { api, unwrap } from "./client";
import { ApiError } from "./errors";

const API = "http://localhost:8000";

function problem(status: number, body: Record<string, unknown>): Response {
  return new Response(JSON.stringify({ status, ...body }), {
    status,
    headers: { "Content-Type": "application/problem+json" },
  });
}

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

describe("client API", () => {
  let fetchMock: ReturnType<typeof vi.fn>;

  beforeEach(() => {
    fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);
    document.cookie = "XSRF-TOKEN=jeton%3Dchiffre; path=/";
  });

  it("envoie un identifiant de requête unique par appel (corrélation des logs avec l'API)", async () => {
    fetchMock.mockImplementation(async () => json(200, { data: {} }));

    await api.GET("/auth/me");
    await api.GET("/auth/me");

    const ids = fetchMock.mock.calls.map((call) => (call[0] as Request).headers.get("X-Request-Id"));
    expect(ids[0]).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/);
    expect(ids[1]).not.toBe(ids[0]);
  });

  it("appelle l'API /v1 avec les cookies et l'en-tête XSRF décodé", async () => {
    fetchMock.mockResolvedValueOnce(json(200, { data: { id: "01J" } }));

    await api.GET("/auth/me");

    const request = fetchMock.mock.calls[0]![0] as Request;
    expect(request.url).toBe(`${API}/v1/auth/me`);
    expect(request.credentials).toBe("include");
    expect(request.headers.get("X-XSRF-TOKEN")).toBe("jeton=chiffre");
    expect(request.headers.get("Accept")).toBe("application/json");
  });

  it("récupère un nouveau jeton CSRF et rejoue une seule fois la requête après un 419", async () => {
    fetchMock
      .mockResolvedValueOnce(problem(419, { type: "x/csrf-token-mismatch", title: "Session expirée" }))
      .mockImplementationOnce(async () => {
        document.cookie = "XSRF-TOKEN=nouveau; path=/";
        return new Response(null, { status: 204 });
      })
      .mockResolvedValueOnce(new Response(null, { status: 204 }));

    const { response } = await api.POST("/auth/logout");

    expect(response.status).toBe(204);
    expect(fetchMock).toHaveBeenCalledTimes(3);
    expect((fetchMock.mock.calls[1]![0] as Request | string).toString()).toContain("/sanctum/csrf-cookie");
    expect((fetchMock.mock.calls[2]![0] as Request).headers.get("X-XSRF-TOKEN")).toBe("nouveau");
  });

  it("obtient un jeton CSRF avant la première requête d'écriture si le cookie est absent", async () => {
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/";
    fetchMock
      .mockImplementationOnce(async () => {
        document.cookie = "XSRF-TOKEN=premier; path=/";
        return new Response(null, { status: 204 });
      })
      .mockResolvedValueOnce(new Response(null, { status: 204 }));

    await api.POST("/auth/logout");

    expect(fetchMock.mock.calls[0]![0]).toBe(`${API}/sanctum/csrf-cookie`);
    expect((fetchMock.mock.calls[1]![0] as Request).headers.get("X-XSRF-TOKEN")).toBe("premier");
  });

  it("partage un seul rafraîchissement CSRF entre requêtes simultanées", async () => {
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/";
    fetchMock.mockImplementation(async (input: Request | string) => {
      if (typeof input === "string") {
        document.cookie = "XSRF-TOKEN=partage; path=/";
      }
      return new Response(null, { status: 204 });
    });

    await Promise.all([api.POST("/auth/logout"), api.POST("/auth/logout"), api.POST("/auth/logout")]);

    const csrfCalls = fetchMock.mock.calls.filter(([input]) => typeof input === "string");
    expect(csrfCalls).toHaveLength(1);
  });

  it("ne rejoue pas indéfiniment si le 419 persiste", async () => {
    fetchMock
      .mockResolvedValueOnce(problem(419, { title: "Session expirée" }))
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
      .mockResolvedValueOnce(problem(419, { title: "Session expirée" }));

    const { response } = await api.POST("/auth/logout");

    expect(response.status).toBe(419);
    expect(fetchMock).toHaveBeenCalledTimes(3);
  });
});

describe("unwrap", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
    document.cookie = "XSRF-TOKEN=jeton; path=/";
  });

  it("renvoie les données en cas de succès", async () => {
    vi.mocked(fetch).mockResolvedValueOnce(json(200, { data: { id: "01J" } }));

    await expect(unwrap(api.GET("/auth/me"))).resolves.toEqual({ data: { id: "01J" } });
  });

  it("transforme une erreur RFC 9457 en ApiError avec les erreurs par champ", async () => {
    vi.mocked(fetch).mockResolvedValueOnce(
      problem(422, {
        type: "https://crm.local/problems/validation",
        title: "Les données envoyées sont invalides.",
        detail: "Les données envoyées sont invalides.",
        errors: { login: ["Identifiants incorrects."] },
      }),
    );

    const error = await unwrap(api.POST("/auth/login", { body: { login: "x", password: "y" } })).catch((e) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(422);
    expect(error.slug).toBe("validation");
    expect(error.fieldErrors).toEqual({ login: ["Identifiants incorrects."] });
    expect(error.firstFieldError("login")).toBe("Identifiants incorrects.");
  });

  it("expose Retry-After sur un 429", async () => {
    vi.mocked(fetch).mockResolvedValueOnce(
      new Response(JSON.stringify({ status: 429, title: "Trop de tentatives." }), {
        status: 429,
        headers: { "Content-Type": "application/problem+json", "Retry-After": "42" },
      }),
    );

    const error = (await unwrap(api.POST("/auth/login", { body: { login: "x", password: "y" } })).catch(
      (e) => e,
    )) as ApiError;

    expect(error.status).toBe(429);
    expect(error.retryAfterSeconds).toBe(42);
  });

  it("produit une erreur réseau lisible si l'API est injoignable", async () => {
    vi.mocked(fetch).mockRejectedValueOnce(new TypeError("Failed to fetch"));

    const error = (await unwrap(api.GET("/auth/me")).catch((e) => e)) as ApiError;

    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(0);
    expect(error.slug).toBe("network");
    expect(error.message).toMatch(/joindre le serveur/);
  });
});
