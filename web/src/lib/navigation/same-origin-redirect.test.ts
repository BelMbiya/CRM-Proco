import { describe, expect, it } from "vitest";

import { sameOriginProxyRedirect } from "./same-origin-redirect";

describe("Mode même origine : la page doit passer par le proxy (Nginx) qui route /v1 vers l'API", () => {
  it("redirige un accès direct au serveur Next (port 3000) vers la même page sur le proxy", () => {
    expect(
      sameOriginProxyRedirect(new URL("http://localhost:3000/administration/supervision?periode=7j"), true, "3000"),
    ).toBe("http://localhost/administration/supervision?periode=7j");
  });

  it("conserve l'hôte (IP du poste) et ne garde que le chemin", () => {
    expect(sameOriginProxyRedirect(new URL("http://192.168.92.143:3000/tickets"), true, "3000")).toBe(
      "http://192.168.92.143/tickets",
    );
  });

  it("ne redirige pas une requête passée par le proxy (port 80 : aucune boucle)", () => {
    expect(sameOriginProxyRedirect(new URL("http://localhost/tickets"), true, "3000")).toBeNull();
  });

  it("ne redirige pas un proxy sur un autre port (ex. 8080)", () => {
    expect(sameOriginProxyRedirect(new URL("http://localhost:8080/tickets"), true, "3000")).toBeNull();
  });

  it("ne fait rien hors mode même origine (API sur une autre origine : accès direct légitime)", () => {
    expect(sameOriginProxyRedirect(new URL("http://localhost:3000/tickets"), false, "3000")).toBeNull();
  });
});
