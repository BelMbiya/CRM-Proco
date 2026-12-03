import { describe, expect, it } from "vitest";

import { ApiError } from "./errors";

const problem = (body: Record<string, unknown>, status = 409) =>
  ApiError.fromProblem(new Response(null, { status }), body);

describe("ApiError", () => {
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
