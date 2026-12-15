import { describe, expect, it } from "vitest";

import { ApiError } from "./errors";

const problem = (body: Record<string, unknown>, status = 409) =>
  ApiError.fromProblem(new Response(null, { status }), body);

describe("ApiError", () => {
  it("ajoute la référence du support au message d'une erreur serveur", () => {
    const response = new Response(null, { status: 500, headers: { "X-Request-Id": "01JF8Z6Q4M3T7V2W9X5Y1A0BCD" } });
    const error = ApiError.fromProblem(response, {
      status: 500,
      title: "Erreur interne.",
      detail: "Erreur interne.",
      request_id: "01JF8Z6Q4M3T7V2W9X5Y1A0BCD",
    });

    expect(error.requestId).toBe("01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
    expect(error.detail).toBe("Erreur interne. Référence : 01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
    expect(error.message).toContain("Référence : 01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
  });

  it("lit la référence dans l'en-tête quand le corps est absent (proxy, passerelle)", () => {
    const response = new Response(null, { status: 502, headers: { "X-Request-Id": "01JF8Z6Q4M3T7V2W9X5Y1A0BCD" } });

    expect(ApiError.fromProblem(response, undefined).requestId).toBe("01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
  });

  it("ne modifie pas le message d'une erreur métier (4xx)", () => {
    const response = new Response(null, { status: 409, headers: { "X-Request-Id": "01JF8Z6Q4M3T7V2W9X5Y1A0BCD" } });
    const error = ApiError.fromProblem(response, { status: 409, detail: "Ressource modifiée." });

    expect(error.detail).toBe("Ressource modifiée.");
    expect(error.requestId).toBe("01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
  });

  it("🛡️ ignore une référence forgée", () => {
    const response = new Response(null, { status: 500, headers: { "X-Request-Id": "<img src=x>" } });

    expect(ApiError.fromProblem(response, { status: 500, request_id: "<script>" }).requestId).toBeNull();
  });

  it("expose le slug, le détail et les membres d'extension", () => {
    const error = problem({
      type: "https://crm.local/problems/customer-phone-taken",
      title: "Numéro déjà attribué.",
      status: 409,
      detail: "Ce numéro appartient déjà à une autre fiche client.",
      existing_customer_id: "01jd4xq0b6n3v6e0m4n4y5tq2r",
    });

    expect(error.slug).toBe("customer-phone-taken");
    expect(error.extension("existing_customer_id")).toBe("01jd4xq0b6n3v6e0m4n4y5tq2r");
    expect(error.extensions).not.toHaveProperty("title");
  });

  it("lit une extension numérique (version courante d'un ticket)", () => {
    expect(problem({ type: "x/ticket-modified", current_version: 4 }, 412).extension("current_version")).toBe("4");
  });

  it("🛡️ ignore une extension qui n'est pas un scalaire", () => {
    expect(
      problem({ type: "x/y", existing_customer_id: { html: "<img>" } }).extension("existing_customer_id"),
    ).toBeNull();
    expect(problem({ type: "x/y" }).extension("absent")).toBeNull();
  });
});
