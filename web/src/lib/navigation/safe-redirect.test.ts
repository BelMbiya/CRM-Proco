import { describe, expect, it } from "vitest";

import { safeRedirect } from "./safe-redirect";

describe("safeRedirect", () => {
  it.each([
    ["/", "/"],
    ["/utilisateurs?page=2", "/utilisateurs?page=2"],
    ["/securite#sessions", "/securite#sessions"],
  ])("conserve un chemin interne : %s", (input, expected) => {
    expect(safeRedirect(input)).toBe(expected);
  });

  it.each([
    null,
    undefined,
    "",
    "https://evil.example/phish",
    "//evil.example",
    "/\\evil.example",
    "javascript:alert(1)",
    "utilisateurs",
  ])("🛡️ refuse une redirection externe ou invalide : %s", (input) => {
    const result = safeRedirect(input);

    expect(result.startsWith("/")).toBe(true);
    expect(result.startsWith("//")).toBe(false);
    expect(result).not.toContain("evil.example");
  });

  it("🛡️ garde sur notre origine un chemin encodé qui imite une URL externe", () => {
    const result = safeRedirect("/%2F%2Fevil.example");

    // Chemin interne encodé (mènera à une 404), jamais une navigation vers un autre site.
    expect(new URL(result, "https://crm.proco.com").origin).toBe("https://crm.proco.com");
  });
});
