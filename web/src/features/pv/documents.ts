import type { Content, TDocumentDefinitions, TableCell } from "pdfmake/interfaces";

import type { CallRecord, CallRow } from "@/features/campaigns/api";
import { clientName } from "@/features/campaigns/call";
import { type Answers, type Question, renderScript, visibleQuestions } from "@/features/campaigns/definition";
import { type TicketDetail, type TimelineEvent, describeEvent } from "@/features/tickets/model";
import type { PdfLogo } from "@/lib/pdf/logo";
import type { PdfDefinition } from "@/lib/pdf/pdfmake";

/**
 * Procès-verbaux en PDF (US-3.6), décrits en données pdfmake par des fonctions PURES (testées) ;
 * le rendu se fait dans un Web Worker (`lib/pdf`). Aucun appel réseau ici.
 */

export type PdfContext = { company: string; generatedBy: string; generatedAt: Date; logo?: PdfLogo | null };

/** Logo de l'entreprise en tête du document (borné : 140 × 48 pt). */
function logoBlock(logo: PdfLogo | null | undefined): Content[] {
  if (!logo) return [];

  return [
    logo.kind === "svg"
      ? ({ svg: logo.data, fit: [140, 48], margin: [0, 0, 0, 10] } as Content)
      : ({ image: logo.data, fit: [140, 48], margin: [0, 0, 0, 10] } as Content),
  ];
}

function isCompanyLine(item: Content, company: string): boolean {
  return (
    typeof item === "object" &&
    item !== null &&
    "style" in item &&
    item.style === "brand" &&
    "text" in item &&
    item.text === company
  );
}

/** Motif saisi lors d'une assignation ou d'un changement de statut (note de résolution pour « Résoudre »). */
export function eventReason(event: TimelineEvent): string | null {
  if (event.type !== "status" && event.type !== "assignment") return null;
  const reason = event.data.reason?.trim();
  if (!reason) return null;

  const resolution = event.type === "status" && event.data.transition?.value === "resolve";
  return `${resolution ? "Note de résolution" : "Motif"} : ${reason}`;
}

const dateTime = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long", timeStyle: "short" });
const formatDate = (iso: string | null | undefined) => (iso ? dateTime.format(new Date(iso)) : "—");

function formatDuration(seconds: number): string {
  return `${Math.floor(seconds / 60)} min ${String(seconds % 60).padStart(2, "0")}`;
}

const STYLES: TDocumentDefinitions["styles"] = {
  brand: { fontSize: 9, color: "#6b7280" },
  title: { fontSize: 17, bold: true, margin: [0, 2, 0, 2] },
  subtitle: { fontSize: 10, color: "#4b5563", margin: [0, 0, 0, 12] },
  section: { fontSize: 11, bold: true, margin: [0, 14, 0, 6] },
  label: { fontSize: 9, color: "#6b7280" },
  value: { fontSize: 10 },
  muted: { fontSize: 9, color: "#9ca3af", italics: true },
};

/** Pied de page en TEXTE : la numérotation est ajoutée par le worker (voir withPageFooter). */
function footerText(ctx: PdfContext): string {
  return `${ctx.company} — généré le ${dateTime.format(ctx.generatedAt)} par ${ctx.generatedBy}`;
}

export function base(ctx: PdfContext, title: string, content: Content[]): PdfDefinition {
  return {
    info: { title, author: ctx.company, creator: ctx.company },
    pageSize: "A4",
    pageMargins: [40, 40, 40, 50],
    defaultStyle: { font: "Roboto", fontSize: 10, lineHeight: 1.2 },
    styles: STYLES,
    pageFooter: footerText(ctx),
    // Avec un logo, la ligne au nom de l'entreprise ferait doublon : le logo la remplace.
    content: [
      ...logoBlock(ctx.logo),
      ...(ctx.logo ? content.filter((item) => !isCompanyLine(item, ctx.company)) : content),
    ],
  };
}

/** Tableau de champs « libellé / valeur » sur deux colonnes. */
function facts(rows: [string, string | null | undefined][]): Content {
  const body: TableCell[][] = rows
    .filter(([, value]) => value !== null && value !== undefined && value !== "")
    .map(([label, value]) => [
      { text: label, style: "label" },
      { text: value ?? "", style: "value" },
    ]);

  return { table: { widths: [130, "*"], body }, layout: "noBorders" };
}

// --- Appels ------------------------------------------------------------------------------------

type CallMeta = Pick<CallRecord, "campaign" | "questionnaire">;

function answerText(question: Question, value: Answers[string]): string {
  if (value === null || value === undefined || value === "" || (Array.isArray(value) && value.length === 0)) {
    return "Sans réponse";
  }
  const labels = new Map(question.options.map((o) => [o.key, o.label]));
  if (Array.isArray(value)) return value.map((key) => labels.get(key) ?? key).join(" ; ");
  if (question.type === "nps") return `${value} / 10`;
  if (typeof value === "string") return labels.get(value) ?? value;
  return String(value);
}

function callContent(call: CallRow, meta: CallMeta): Content[] {
  const definition = meta.questionnaire.definition;
  const answers = call.answers as Answers;
  const variables: Record<string, string | null> = {
    "client.nom": clientName(call),
    "client.telephone": call.contact.phone_display,
    "agent.nom": call.agent.name,
    "agent.prenom": call.agent.name.split(" ")[0] ?? call.agent.name,
    "campagne.nom": meta.campaign.name,
    "campagne.periode": meta.campaign.period_label,
    commanditaire: meta.campaign.sponsor,
  };

  const rows: TableCell[][] = visibleQuestions(definition, answers).map((question, index) => {
    const text = answerText(question, answers[question.key]);
    return [
      { text: `${index + 1}. ${renderScript(question.label, variables)}`, style: "value" },
      { text, style: text === "Sans réponse" ? "muted" : "value", bold: text !== "Sans réponse" },
    ];
  });

  return [
    {
      text: meta.campaign.sponsor ? `${meta.campaign.sponsor} · ${meta.campaign.name}` : meta.campaign.name,
      style: "brand",
    },
    { text: "Procès-verbal d'appel", style: "title" },
    { text: `${call.outcome.label} — ${formatDate(call.ended_at)}`, style: "subtitle" },
    facts([
      ["Campagne", meta.campaign.name],
      ["Commanditaire", meta.campaign.sponsor],
      ["Période ciblée", meta.campaign.period_label],
      ["Questionnaire", `${meta.questionnaire.name} (version ${meta.questionnaire.number})`],
      ["Agent", call.agent.name],
      ["Début de l'appel", formatDate(call.started_at)],
      ["Durée", formatDuration(call.duration_seconds)],
      ["Numéro appelé", call.contact.phone_display],
      ["Client", clientName(call) ?? "Non identifié"],
      ["Issue", call.outcome.label],
      ["Rappel prévu", call.callback_at ? formatDate(call.callback_at) : null],
      ["Ticket créé", call.ticket?.reference],
    ]),
    { text: "Questions et réponses", style: "section" },
    rows.length > 0
      ? {
          table: { headerRows: 0, widths: ["*", 170], body: rows },
          layout: "lightHorizontalLines",
        }
      : { text: "Aucune question posée (client non joint).", style: "muted" },
    ...(call.notes
      ? [
          { text: "Notes de l'agent", style: "section" },
          { text: call.notes, style: "value" },
        ]
      : []),
  ] as Content[];
}

export function callPvDocument(record: CallRecord, ctx: PdfContext): PdfDefinition {
  return base(ctx, `PV d'appel — ${record.contact.phone_display}`, callContent(record, record));
}

/** Recueil : un PV par appel, chacun sur sa page (sélection filtrée d'une campagne). */
export function callsBookDocument(calls: CallRow[], meta: CallMeta, ctx: PdfContext): PdfDefinition {
  const content = calls.flatMap((call, index) => {
    const section = callContent(call, meta);
    return index === 0 ? section : [{ text: "", pageBreak: "before" } as Content, ...section];
  });

  return base(ctx, `Recueil de PV — ${meta.campaign.name}`, content);
}

// --- Tickets -----------------------------------------------------------------------------------

/**
 * PV d'un ticket : fiche, description, échanges et étapes. 🛡️ Notes internes exclues par défaut
 * (le PV peut être remis au client ou à un tiers).
 */
export function ticketPvDocument(
  ticket: TicketDetail,
  events: TimelineEvent[],
  ctx: PdfContext,
  options: { includeInternal?: boolean } = {},
): PdfDefinition {
  const category = ticket.category
    ? ticket.category.parent
      ? `${ticket.category.parent.name} › ${ticket.category.name}`
      : ticket.category.name
    : null;

  const shown = events.filter(
    (event) =>
      event.type !== "sla" && !(event.type === "comment" && event.data.is_internal && !options.includeInternal),
  );

  const history: TableCell[][] = shown.map((event) => {
    const who = event.actor?.name ?? "Système";
    const what =
      event.type === "comment"
        ? `${event.data.is_internal ? "Note interne" : "Échange client"} : ${event.data.body}`
        : event.type === "attachment"
          ? `Pièce jointe : ${event.data.name}`
          : describeEvent(event);
    const reason = eventReason(event);
    return [
      { text: formatDate(event.at), style: "label" },
      {
        stack: [
          { text: [{ text: `${who} `, bold: true }, what], style: "value" },
          ...(reason ? [{ text: reason, style: "value", italics: true, color: "#374151", margin: [0, 2, 0, 0] }] : []),
        ],
      },
    ] as TableCell[];
  });

  return base(ctx, `PV du ticket ${ticket.reference}`, [
    { text: ctx.company, style: "brand" },
    { text: `Procès-verbal du ticket ${ticket.reference}`, style: "title" },
    { text: ticket.subject, style: "subtitle" },
    facts([
      [
        "Client",
        ticket.customer ? `${ticket.customer.name}${ticket.customer.phone ? ` · ${ticket.customer.phone}` : ""}` : null,
      ],
      ["Catégorie", category],
      ["Priorité", ticket.priority.label],
      ["Canal", ticket.channel.label],
      ["Statut", ticket.status.label],
      ["Équipe", ticket.team?.name],
      ["Assigné à", ticket.assignee?.name],
      ["Créé par", ticket.created_by?.name],
      ["Créé le", formatDate(ticket.created_at)],
      ["Première réponse", ticket.first_response_at ? formatDate(ticket.first_response_at) : null],
      ["Résolu le", ticket.resolved_at ? formatDate(ticket.resolved_at) : null],
      ["Clos le", ticket.closed_at ? formatDate(ticket.closed_at) : null],
    ]),
    { text: "Description de la plainte", style: "section" },
    { text: ticket.description, style: "value" },
    { text: "Déroulé", style: "section" },
    history.length > 0
      ? { table: { widths: [110, "*"], body: history }, layout: "lightHorizontalLines" }
      : { text: "Aucun échange enregistré.", style: "muted" },
  ]);
}
