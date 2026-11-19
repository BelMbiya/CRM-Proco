import { describe, expect, it } from "vitest";

import type { Permission } from "@/lib/auth/permissions";

import { NAVIGATION, visibleNavigation } from "./navigation";

const user = (...permissions: Permission[]) => ({ permissions });

describe("visibleNavigation", () => {
  it("montre à tout utilisateur connecté les entrées sans permission requise", () => {
    const groups = visibleNavigation(user());

    expect(groups.flatMap((g) => g.items.map((i) => i.href))).toContain("/");
  });

  it("masque les entrées dont la permission manque", () => {
    const hrefs = visibleNavigation(user()).flatMap((g) => g.items.map((i) => i.href));

    expect(hrefs).not.toContain("/administration/utilisateurs");
    expect(hrefs).not.toContain("/administration/audit");
  });

  it("supprime un groupe dont toutes les entrées sont masquées", () => {
    const labels = visibleNavigation(user()).map((g) => g.label);

    expect(labels).not.toContain("Administration");
  });

  it("n'affiche jamais une entrée dont la page n'est pas encore livrée", () => {
    const everything = user("users.view", "roles.view", "audit.view", "settings.view");
    const hrefs = visibleNavigation(everything).flatMap((g) => g.items.map((i) => i.href));
    const unavailable = NAVIGATION.flatMap((g) => g.items)
      .filter((i) => !i.available)
      .map((i) => i.href);

    for (const href of unavailable) {
      expect(hrefs).not.toContain(href);
    }
  });

  it("déclare des chemins uniques et internes", () => {
    const hrefs = NAVIGATION.flatMap((g) => g.items.map((i) => i.href));

    expect(new Set(hrefs).size).toBe(hrefs.length);
    hrefs.forEach((href) => expect(href.startsWith("/")).toBe(true));
  });
});
