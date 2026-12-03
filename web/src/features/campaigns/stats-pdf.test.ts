import * as pdfMakeModule from "pdfmake/build/pdfmake";
import * as vfsModule from "pdfmake/build/vfs_fonts";
import { describe, expect, it } from "vitest";

import { resolvePdfMake, resolveVfs, withPageFooter } from "@/lib/pdf/pdfmake";

import type { CampaignStats } from "./stats";
import { statsDocument } from "./stats-pdf";

const pdfMake = resolvePdfMake<typeof pdfMakeModule>(pdfMakeModule);
const vfs = resolveVfs(vfsModule);

const ctx = { company: "Proco&Cie", generatedBy: "Sarah Mukendi", generatedAt: new Date("2026-12-01T10:00:00Z") };
const counts = {
  calls: 4,
  reached: 3,
  completed: 1,
  refused: 2,
  callbacks: 0,
  unreached: 1,
  talk_seconds: 240,
  average_duration_seconds: 60,
};
const data: CampaignStats = {
  period: { from: "2026-11-30", to: "2026-12-01" },
  totals: { ...counts, agents: 1, campaigns: 1 },
  outcomes: { completed: 1, refused: 2, no_answer: 1 },
  daily: [
    { date: "2026-11-30", calls: 3, completed: 1 },
    { date: "2026-12-01", calls: 1, completed: 0 },
  ],
  campaigns: [
    {
      id: "c",
      name: "RNPS Détracteurs",
      status: { value: "active", label: "Active" },
      ...counts,
      agents: 1,
      contacts: { total: 10, done: 5 },
    },
  ],
  agents: [{ id: "a", name: "Awa Diallo", team: { id: "t", name: "Service client" }, ...counts, campaigns: 1 }],
};
const steering = { campaign: null, team: null, agent: null, steering: true };
const text = (value: unknown) => JSON.stringify(value);

describe("PDF des statistiques", () => {
  it("pilotage : indicateurs, issues, campagnes avec avancement, agents", () => {
    const content = text(statsDocument(data, steering, ctx).content);
    for (const part of [
      "Statistiques des campagnes",
      "RNPS Détracteurs",
      "5/10",
      "Awa Diallo",
      "Service client",
      "25 %",
    ])
      expect(content).toContain(part);
    expect(content).toContain("Du 30 novembre 2026 au 1 décembre 2026");
  });

  it("A4 portrait, comme les autres PDF de l'application", async () => {
    const definition = statsDocument(data, steering, ctx);
    expect(definition.pageOrientation ?? "portrait").toBe("portrait");
    pdfMake.addVirtualFileSystem(vfs);
    const bytes = await (
      pdfMake.createPdf(withPageFooter(structuredClone(definition))) as unknown as {
        getBuffer: () => Promise<Uint8Array>;
      }
    ).getBuffer();
    expect(new TextDecoder("latin1").decode(bytes)).toMatch(/MediaBox \[0 0 595\.28 841\.89\]/);
  });

  it("le graphique tient dans la largeur utile de la page (515 pt)", () => {
    const widths = [...text(statsDocument(data, steering, ctx).content).matchAll(/"x2":(\d+)/g)].map((m) =>
      Number(m[1]),
    );
    expect(widths.length).toBeGreaterThan(0);
    expect(Math.max(...widths)).toBeLessThanOrEqual(515);
  });

  it("affiche les filtres appliqués", () => {
    const content = text(
      statsDocument(data, { ...steering, campaign: "RNPS Détracteurs", team: "Nord", agent: "Awa Diallo" }, ctx)
        .content,
    );
    expect(content).toContain("Équipe : Nord");
    expect(content).not.toContain("toutes");
  });

  it("🛡️ agent : ni tableau par agent, ni équipe, ni avancement, même si les données les contenaient", () => {
    const content = text(statsDocument(data, { ...steering, agent: "Awa Diallo", steering: false }, ctx).content);
    expect(content).toContain("Mes statistiques d'appels");
    for (const part of ["Par agent", "Service client", "5/10", "Liste traitée"]) expect(content).not.toContain(part);
  });

  it("sans appel : aucun taux trompeur", () => {
    const none = Object.fromEntries(Object.keys(counts).map((key) => [key, 0])) as typeof counts;
    const content = text(
      statsDocument(
        { ...data, totals: { ...none, agents: 0, campaigns: 0 }, outcomes: {}, campaigns: [], agents: [] },
        steering,
        ctx,
      ).content,
    );
    expect(content).not.toContain("0 %");
  });

  it("une longue période n'a pas de graphique illisible", () => {
    const daily = Array.from({ length: 200 }, (_, index) => ({ date: `2026-01-${index}`, calls: 1, completed: 0 }));
    expect(text(statsDocument({ ...data, daily }, steering, ctx).content)).not.toContain("canvas");
  });

  it("⚡ transmissible au worker (données seules) et rendu en PDF", async () => {
    const definition = structuredClone(statsDocument(data, steering, ctx));
    pdfMake.addVirtualFileSystem(vfs);
    const bytes = await (
      pdfMake.createPdf(withPageFooter(definition)) as unknown as { getBuffer: () => Promise<Uint8Array> }
    ).getBuffer();
    expect(new TextDecoder().decode(bytes.slice(0, 5))).toBe("%PDF-");
  });
});
