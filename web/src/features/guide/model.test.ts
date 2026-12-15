import { describe, expect, it } from "vitest";

import manifest from "./guides.json";
import { GUIDES, formatDuration, guideSearchParams, parseGuide, videoUrl, visibleGuides } from "./model";

const user = (...permissions: string[]) => ({ permissions });

describe("catalogue des guides", () => {
  it("chaque guide a une vidéo, des sous-titres et au moins un chapitre", () => {
    for (const guide of GUIDES) {
      expect(guide.chapters.length).toBeGreaterThan(0);
      expect(videoUrl(guide, "mp4")).toMatch(new RegExp(`^/videos/guide/${guide.slug}\\.mp4(\\?v=[0-9a-f]{10})?$`));
      expect(guide.durationSeconds).toBeGreaterThan(0);
    }
  });

  it("un agent ne voit que les guides de ce qu'il peut faire", () => {
    const slugs = visibleGuides(user("tickets.view", "tickets.create", "customers.view")).map((g) => g.slug);

    expect(slugs).toContain("01-se-connecter");
    expect(slugs).toContain("02-enregistrer-une-plainte");
    expect(slugs).not.toContain("07-piloter-une-campagne");
    expect(slugs).not.toContain("10-creer-un-utilisateur");
  });

  it("chaque vidéo du manifeste a son public : aucune n'est écartée en silence", () => {
    expect(GUIDES.map((g) => g.slug)).toEqual(manifest.map((entry) => entry.slug));
  });

  it("le détail des métriques de supervision est réservé à qui peut superviser", () => {
    const slug = "15-donnees-detaillees";

    expect(visibleGuides(user("tickets.view", "campaigns.view")).map((g) => g.slug)).not.toContain(slug);
    expect(visibleGuides(user("system.monitor")).map((g) => g.slug)).toContain(slug);
  });

  it("sans profil chargé : seulement les guides ouverts à tous", () => {
    expect(visibleGuides(null).every((guide) => guide.permission === undefined)).toBe(true);
  });
});

describe("adresse des fichiers d'un guide", () => {
  // Une vidéo refaite garde son nom : l'empreinte du rendu change l'adresse, sinon le navigateur
  // rejouerait l'ancienne vidéo (en cache) face aux nouveaux chapitres.
  it("ajoute l'empreinte du rendu aux trois fichiers", () => {
    const guide = { slug: "06-poste-d-appel", version: "0123456789" };

    expect(videoUrl(guide, "mp4")).toBe("/videos/guide/06-poste-d-appel.mp4?v=0123456789");
    expect(videoUrl(guide, "vtt")).toBe("/videos/guide/06-poste-d-appel.vtt?v=0123456789");
    expect(videoUrl(guide, "jpg")).toBe("/videos/guide/06-poste-d-appel.jpg?v=0123456789");
  });

  it("sans empreinte : adresse simple", () => {
    expect(videoUrl({ slug: "01-se-connecter" }, "mp4")).toBe("/videos/guide/01-se-connecter.mp4");
  });

  it("ignore une empreinte mal formée plutôt que de la recopier dans l'adresse", () => {
    expect(videoUrl({ slug: "01-se-connecter", version: "x&y=<script>" }, "mp4")).toBe(
      "/videos/guide/01-se-connecter.mp4",
    );
  });
});

describe("guide choisi dans l'URL (?video=)", () => {
  const all = visibleGuides(user("users.create", "tickets.view", "campaigns.manage"));

  it("retrouve un guide visible", () => {
    expect(parseGuide(new URLSearchParams("video=10-creer-un-utilisateur"), all)?.slug).toBe("10-creer-un-utilisateur");
  });

  it("🛡️ ignore une valeur inconnue ou forgée", () => {
    for (const value of ["../../etc/passwd", "javascript:alert(1)", "01-se-connecter.mp4", ""]) {
      expect(parseGuide(new URLSearchParams({ video: value }), all)).toBeNull();
    }
  });

  it("🛡️ ignore un guide existant mais hors des permissions", () => {
    const agent = visibleGuides(user("tickets.view"));
    expect(parseGuide(new URLSearchParams("video=10-creer-un-utilisateur"), agent)).toBeNull();
  });

  it("aller-retour avec l'URL", () => {
    expect(guideSearchParams("03-traiter-un-ticket").toString()).toBe("video=03-traiter-un-ticket");
    expect(guideSearchParams(null).toString()).toBe("");
  });
});

describe("formatDuration", () => {
  it("minutes et secondes", () => {
    expect(formatDuration(58)).toBe("0:58");
    expect(formatDuration(65)).toBe("1:05");
  });
});
