import * as pdfMakeModule from "pdfmake/build/pdfmake";
import * as vfsModule from "pdfmake/build/vfs_fonts";
import { describe, expect, it } from "vitest";

import type { CallRecord } from "@/features/campaigns/api";
import type { TicketDetail, TimelineEvent } from "@/features/tickets/model";

import { resolvePdfMake, resolveVfs, withPageFooter } from "@/lib/pdf/pdfmake";

import { callPvDocument, callsBookDocument, ticketPvDocument } from "./documents";

// Même chargement que le worker (pdf.worker.ts) : le test couvre le chemin réel.
const pdfMake = resolvePdfMake<typeof pdfMakeModule>(pdfMakeModule);
const vfs = resolveVfs(vfsModule);

const ctx = { company: "Proco&Cie", generatedBy: "Grâce Ilunga", generatedAt: new Date("2026-11-23T10:00:00Z") };

const record: CallRecord = {
  id: "01jtcall000000000000000000",
  started_at: "2026-11-23T08:55:00Z",
  ended_at: "2026-11-23T09:00:00Z",
  duration_seconds: 300,
  outcome: { value: "completed", label: "Entretien abouti" },
  agent: { id: "a", name: "Esther Lemande" },
  contact: { id: "c", phone: "+243815698378", phone_display: "+243 81 569 8378", name: "Kale" },
  customer: null,
  answers: { consent: "yes", reason: ["sms", "time"], score: 9 },
  notes: "Client satisfait du rappel.",
  callback_at: null,
  ticket: { id: "t", reference: "PRC-2026-000042" },
  campaign: { id: "k", name: "RNPS Détracteurs", sponsor: "Vodacom Congo", period_label: "Mars 2026" },
  questionnaire: {
    version_id: "v",
    number: 2,
    name: "RNPS",
    definition: {
      intro: null,
      closing: null,
      questions: [
        {
          key: "consent",
          type: "single_choice",
          label: "Bonjour, {commanditaire} vous appelle : avez-vous quelques minutes ?",
          help: null,
          required: true,
          options: [
            { key: "yes", label: "Oui", action: null },
            { key: "no", label: "Non", action: "end_call" },
          ],
          min: null,
          max: null,
          visible_if: null,
        },
        {
          key: "reason",
          type: "multiple_choice",
          label: "Raisons",
          help: null,
          required: true,
          options: [
            { key: "time", label: "Pas le temps", action: null },
            { key: "sms", label: "SMS non reçu", action: null },
          ],
          min: null,
          max: null,
          visible_if: { question: "consent", equals: ["yes"] },
        },
        {
          key: "detail",
          type: "long_text",
          label: "Précisions",
          help: null,
          required: false,
          options: [],
          min: null,
          max: null,
          visible_if: null,
        },
        {
          key: "score",
          type: "nps",
          label: "Note",
          help: null,
          required: false,
          options: [],
          min: null,
          max: null,
          visible_if: null,
        },
      ],
    },
  },
};

/** Tout le texte d'un document pdfmake, à plat (pour vérifier le contenu sans rendu). */
function textOf(node: unknown): string {
  if (typeof node === "string" || typeof node === "number") return String(node);
  if (Array.isArray(node)) return node.map(textOf).join(" ");
  if (node && typeof node === "object")
    return Object.values(node as Record<string, unknown>)
      .map(textOf)
      .join(" ");
  return "";
}

describe("PV d'un appel", () => {
  const doc = callPvDocument(record, ctx);
  const text = textOf(doc.content);

  it("reprend la campagne, l'agent, le numéro, la durée et l'issue", () => {
    expect(text).toContain("RNPS Détracteurs");
    expect(text).toContain("Vodacom Congo");
    expect(text).toContain("Esther Lemande");
    expect(text).toContain("+243 81 569 8378");
    expect(text).toContain("5 min 00");
    expect(text).toContain("Entretien abouti");
    expect(text).toContain("PRC-2026-000042");
  });

  it("écrit les questions telles qu'entendues (variables remplies) et les réponses en clair", () => {
    expect(text).toContain("Bonjour, Vodacom Congo vous appelle");
    expect(text).toContain("SMS non reçu ; Pas le temps");
    expect(text).toContain("9 / 10");
    expect(text).toContain("Sans réponse"); // question facultative non répondue
  });

  it("indique l'auteur et la date de génération en pied de page, numéroté par le worker", () => {
    expect(doc.pageFooter).toContain("Grâce Ilunga");
    const footer = textOf((withPageFooter(doc).footer as (page: number, pages: number) => unknown)(1, 2));
    expect(footer).toContain("Grâce Ilunga");
    expect(footer).toContain("1 / 2");
  });

  it("s'envoie au worker : uniquement des données clonables, jamais de fonction (postMessage)", () => {
    // Régression : un pied de page en fonction faisait échouer TOUTE génération (DataCloneError).
    expect(() => structuredClone(doc)).not.toThrow();
    expect(() => structuredClone(callsBookDocument([record], record, ctx))).not.toThrow();
  });

  it("se rend réellement en PDF par le même chemin que le worker (clone puis pied de page)", async () => {
    pdfMake.addVirtualFileSystem(vfs);
    const buffer = await pdfMake.createPdf(withPageFooter(structuredClone(doc))).getBuffer();

    expect(buffer.length).toBeGreaterThan(1000);
    expect(new TextDecoder().decode(buffer.subarray(0, 5))).toBe("%PDF-");
  }, 20_000);
});

describe("recueil de PV", () => {
  it("un PV par appel, chacun sur sa page", () => {
    const second = { ...record, id: "01jtcall000000000000000001", agent: { id: "b", name: "Laure Mbelo" } };
    const doc = callsBookDocument([record, second], record, ctx);
    const text = textOf(doc.content);

    expect(text).toContain("Esther Lemande");
    expect(text).toContain("Laure Mbelo");
    expect(JSON.stringify(doc.content)).toContain('"pageBreak":"before"');
  });
});

describe("PV d'un ticket", () => {
  const ticket = {
    id: "t",
    reference: "PRC-2026-000042",
    subject: "Coupure internet",
    description: "Plus de connexion depuis hier.",
    status: { value: "resolved", label: "Résolu" },
    priority: { value: "high", label: "Haute" },
    channel: { value: "phone", label: "Téléphone" },
    category: { id: "c", name: "Lenteur", parent: { id: "p", name: "Réseau" } },
    team: { id: "e", name: "Support" },
    assignee: { id: "u", name: "Awa Diallo", username: "awa" },
    created_by: { id: "s", name: "Sarah Kabeya", username: "sarah" },
    customer: { id: "k", name: "Bel'ami Mbiya", phone: "+243839619616" },
    created_at: "2026-11-20T09:42:00Z",
    first_response_at: "2026-11-20T11:55:00Z",
    resolved_at: null,
    closed_at: null,
  } as unknown as TicketDetail;

  const events: TimelineEvent[] = [
    {
      type: "comment",
      at: "2026-11-20T10:00:00Z",
      actor: { id: "s", name: "Sarah Kabeya", username: "sarah" },
      data: { id: "1", body: "Regarde ta connexion", is_internal: false },
    },
    {
      type: "comment",
      at: "2026-11-20T10:05:00Z",
      actor: { id: "s", name: "Sarah Kabeya", username: "sarah" },
      data: { id: "2", body: "Note confidentielle", is_internal: true },
    },
  ];

  it("contient la fiche, la description et les échanges avec le client", () => {
    const text = textOf(ticketPvDocument(ticket, events, ctx).content);

    expect(text).toContain("PRC-2026-000042");
    expect(text).toContain("Réseau › Lenteur");
    expect(text).toContain("Plus de connexion depuis hier.");
    expect(text).toContain("Regarde ta connexion");
  });

  it("reprend les motifs : assignation, démarrage, note de résolution, clôture", () => {
    const actor = { id: "u", name: "Awa Diallo", username: "awa" };
    const withReasons: TimelineEvent[] = [
      ...events,
      {
        type: "assignment",
        at: "2026-11-20T10:10:00Z",
        actor,
        data: {
          from_assignee: null,
          to_assignee: actor,
          from_team: null,
          to_team: null,
          reason: "Spécialiste facturation",
        },
      },
      {
        type: "status",
        at: "2026-11-20T10:20:00Z",
        actor,
        data: {
          from: { value: "assigned", label: "Assigné" },
          to: { value: "in_progress", label: "En cours" },
          transition: { value: "start", label: "Démarrer" },
          reason: "Vérification du compte",
          duration_seconds: 60,
        },
      },
      {
        type: "status",
        at: "2026-11-20T11:20:00Z",
        actor,
        data: {
          from: { value: "in_progress", label: "En cours" },
          to: { value: "resolved", label: "Résolu" },
          transition: { value: "resolve", label: "Résoudre" },
          reason: "Compteur remplacé",
          duration_seconds: 3600,
        },
      },
      {
        type: "status",
        at: "2026-11-20T12:20:00Z",
        actor,
        data: {
          from: { value: "resolved", label: "Résolu" },
          to: { value: "closed", label: "Clos" },
          transition: { value: "close", label: "Clore" },
          reason: null,
          duration_seconds: 3600,
        },
      },
    ];
    const text = textOf(ticketPvDocument(ticket, withReasons, ctx).content);

    expect(text).toContain("Motif : Spécialiste facturation");
    expect(text).toContain("Motif : Vérification du compte");
    expect(text).toContain("Note de résolution : Compteur remplacé");
    expect(text).toContain("a clos le ticket");
    expect(text).not.toContain("Motif : null");
  });

  it("le logo remplace la ligne au nom de l'entreprise (pas de doublon), le reste du document est intact", () => {
    const ticketDoc = ticketPvDocument(ticket, [], {
      ...ctx,
      logo: { kind: "image", data: "data:image/jpeg;base64,AAAA" },
    });
    const text = textOf(ticketDoc.content);
    expect(text).not.toContain("Proco&Cie");
    expect(text).toContain("PRC-2026-000042");
    expect(textOf(ticketPvDocument(ticket, [], ctx).content)).toContain("Proco&Cie");
  });

  it("🛡️ exclut les notes internes par défaut", () => {
    expect(textOf(ticketPvDocument(ticket, events, ctx).content)).not.toContain("Note confidentielle");
  });

  it("s'envoie au worker sans erreur de clonage", () => {
    expect(() => structuredClone(ticketPvDocument(ticket, events, ctx))).not.toThrow();
    expect(textOf(ticketPvDocument(ticket, events, ctx, { includeInternal: true }).content)).toContain(
      "Note confidentielle",
    );
  });
});

describe("logo de l'entreprise dans les PDF", () => {
  const logo = { kind: "image" as const, data: "data:image/png;base64,iVBORw0KGgo=" };

  it("en tête de chaque document quand l'entreprise a un logo", () => {
    for (const doc of [
      callPvDocument(record, { ...ctx, logo }),
      callsBookDocument([record], record, { ...ctx, logo }),
    ]) {
      expect(JSON.stringify((doc.content as unknown[])[0])).toContain("data:image/png;base64");
    }
  });

  it("logo SVG accepté tel quel", () => {
    const doc = callPvDocument(record, {
      ...ctx,
      logo: { kind: "svg", data: "<svg xmlns='http://www.w3.org/2000/svg'/>" },
    });
    expect(JSON.stringify((doc.content as unknown[])[0])).toContain("<svg");
  });

  it("sans logo : aucun emplacement vide", () => {
    expect(JSON.stringify(callPvDocument(record, ctx).content)).not.toContain('"image"');
  });
});
