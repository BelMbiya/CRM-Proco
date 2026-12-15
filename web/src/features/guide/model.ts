import { z } from "zod";

import { type CurrentUser, type Permission, can } from "@/lib/auth/permissions";

import manifest from "./guides.json";

/**
 * Guides vidéo : une courte vidéo par opération importante (voix off, sous-titres, chapitres).
 * Les fichiers sont statiques (public/videos/guide/) ; `guides.json` est produit avec eux
 * (durée, chapitres calés sur la voix). Ce module ajoute ce qui relève du métier : le public visé
 * et la permission qui rend le guide pertinent.
 */
export type GuideChapter = { start: number; text: string };

export type Guide = {
  slug: string;
  title: string;
  durationSeconds: number;
  /** Empreinte du rendu (10 caractères hexadécimaux) : change l'adresse quand la vidéo est refaite. */
  version?: string;
  chapters: GuideChapter[];
  audience: string;
  summary: string;
  /** Aucune : guide utile à tout utilisateur connecté. */
  permission?: Permission;
};

const AUDIENCE: Record<string, Pick<Guide, "audience" | "summary" | "permission">> = {
  "01-se-connecter": {
    audience: "Tous",
    summary: "Connexion, double authentification, mot de passe temporaire et sessions.",
  },
  "02-enregistrer-une-plainte": {
    audience: "Agents",
    summary:
      "Identifier l'appelant, éviter les doublons, créer la fiche d'un numéro inconnu, catégorie, priorité, référence et échéance.",
    permission: "tickets.create",
  },
  "03-traiter-un-ticket": {
    audience: "Agents, superviseurs",
    summary:
      "File et filtres, vues, statuts, prise en charge, échange client et note interne, attente, résolution, réouverture, clôture et PV.",
    permission: "tickets.view",
  },
  "04-trouver-vite": {
    audience: "Tous",
    summary: "Palette Ctrl+K, recherche dans la file et notifications.",
  },
  "05-fiche-client": {
    audience: "Agents",
    summary: "Coordonnées, plaintes en cours, historique et nouveau ticket rattaché.",
    permission: "customers.view",
  },
  "06-poste-d-appel": {
    audience: "Agents de campagne",
    summary: "Ma base, appel suivant, questions et issue, rappels, appels hors base, PV et enchaînement automatique.",
    permission: "campaigns.call",
  },
  "07-piloter-une-campagne": {
    audience: "Superviseurs",
    summary: "Liste d'appels, import, règles, statistiques et export.",
    permission: "campaigns.manage",
  },
  "08-concevoir-un-questionnaire": {
    audience: "Superviseurs, qualité",
    summary:
      "Rôles, accroche et variables, types de questions, effets des réponses, conditions, modèles, aperçu et versions.",
    permission: "campaigns.manage",
  },
  "09-tableau-de-bord": {
    audience: "Superviseurs",
    summary: "Période, filtres, indicateurs, respect des délais et activité.",
    permission: "tickets.view",
  },
  "10-creer-un-utilisateur": {
    audience: "Administrateurs",
    summary: "Création du compte, rôle et mot de passe temporaire.",
    permission: "users.create",
  },
  "11-repartir-les-bases": {
    audience: "Superviseurs",
    summary: "Import avec attribution, bases de chaque agent, répartir ou équilibrer les numéros non attribués.",
    permission: "campaigns.manage",
  },
  "14-detail-d-une-question": {
    audience: "Superviseurs, qualité",
    summary: "Résultats filtrés, détail d'une question : répartition des réponses, NPS, moyenne.",
    permission: "campaigns.view",
  },
  "15-donnees-detaillees": {
    audience: "Administrateurs",
    summary: "Supervision : chiffres exacts d'un graphique, pic, tri et export CSV.",
    permission: "system.monitor",
  },
};

export const GUIDES: readonly Guide[] = manifest.flatMap((entry) => {
  const meta = AUDIENCE[entry.slug];
  return meta ? [{ ...entry, ...meta }] : [];
});

export function visibleGuides(user: Pick<CurrentUser, "permissions"> | null | undefined): Guide[] {
  return GUIDES.filter((guide) => !guide.permission || can(user, guide.permission));
}

const VERSION = /^[0-9a-f]{10}$/;

export function videoUrl(guide: Pick<Guide, "slug" | "version">, kind: "mp4" | "vtt" | "jpg"): string {
  const path = `/videos/guide/${guide.slug}.${kind}`;
  return guide.version && VERSION.test(guide.version) ? `${path}?v=${guide.version}` : path;
}

const slugSchema = z
  .string()
  .regex(/^\d{2}-[a-z-]+$/)
  .nullable()
  .catch(null);

/** Guide ouvert, porté par l'URL (« ?video=03-traiter-un-ticket ») : uniquement parmi les guides visibles. */
export function parseGuide(params: URLSearchParams, visible: readonly Guide[]): Guide | null {
  const slug = slugSchema.parse(params.get("video"));

  return slug === null ? null : (visible.find((guide) => guide.slug === slug) ?? null);
}

export function guideSearchParams(slug: string | null): URLSearchParams {
  return new URLSearchParams(slug ? { video: slug } : {});
}

export function formatDuration(seconds: number): string {
  const whole = Math.round(seconds);
  return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, "0")}`;
}
