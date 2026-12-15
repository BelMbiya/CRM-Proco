import {
  ActivityIcon,
  ChartColumnIcon,
  ChartPieIcon,
  CirclePlayIcon,
  ClipboardListIcon,
  FolderTreeIcon,
  HomeIcon,
  KeyRoundIcon,
  NetworkIcon,
  type LucideIcon,
  MegaphoneIcon,
  ScrollTextIcon,
  SettingsIcon,
  ShieldCheckIcon,
  ShieldIcon,
  TicketIcon,
  TicketPlusIcon,
  UsersIcon,
  UsersRoundIcon,
} from "lucide-react";

import { type CurrentUser, type Permission, can } from "@/lib/auth/permissions";

export type NavItem = {
  label: string;
  href: string;
  icon: LucideIcon;
  /** Permission requise pour voir l'entrée (aucune = tout utilisateur connecté). */
  permission?: Permission;
  /** Page livrée : une entrée non livrée n'est jamais affichée. */
  available: boolean;
  /** Mots-clés supplémentaires pour la palette Ctrl+K. */
  keywords?: string[];
};

export type NavGroup = { label: string; items: NavItem[] };

/**
 * Plan de navigation unique : barre latérale ET palette de commandes (Ctrl+K).
 * L'interface masque ce que l'utilisateur ne peut pas faire ; l'API refuse de toute façon (403).
 */
export const NAVIGATION: NavGroup[] = [
  {
    label: "Pilotage",
    items: [
      { label: "Accueil", href: "/", icon: HomeIcon, available: true },
      {
        label: "Tableau de bord",
        href: "/tableau-de-bord",
        icon: ChartColumnIcon,
        permission: "tickets.view",
        available: true,
        keywords: ["indicateurs", "statistiques", "sla", "pilotage"],
      },
      {
        label: "Activité",
        href: "/activite",
        icon: ActivityIcon,
        permission: "tickets.view",
        available: true,
        keywords: ["résolus", "clos", "compteurs", "performance", "agents", "mon activité"],
      },
    ],
  },
  {
    label: "Relation client",
    items: [
      {
        label: "Tickets",
        href: "/tickets",
        icon: TicketIcon,
        permission: "tickets.view",
        available: true,
        keywords: ["plaintes", "réclamations", "file"],
      },
      {
        label: "Nouveau ticket",
        href: "/tickets/nouveau",
        icon: TicketPlusIcon,
        permission: "tickets.create",
        available: true,
        keywords: ["appel", "créer", "plainte"],
      },
      {
        label: "Clients",
        href: "/clients",
        icon: UsersRoundIcon,
        permission: "customers.view",
        available: true,
        keywords: ["appelant", "téléphone", "fiche"],
      },
    ],
  },
  {
    label: "Campagnes",
    items: [
      {
        label: "Campagnes d'appels",
        href: "/campagnes",
        icon: MegaphoneIcon,
        permission: "campaigns.view",
        available: true,
        keywords: ["appels sortants", "sondage", "enquête", "rnps", "relance"],
      },
      {
        label: "Statistiques d'appels",
        href: "/campagnes/statistiques",
        icon: ChartPieIcon,
        permission: "campaigns.view",
        available: true,
        keywords: ["statistiques", "agents", "productivité", "résultats", "taux", "campagne"],
      },
      {
        label: "Questionnaires",
        href: "/campagnes/questionnaires",
        icon: ClipboardListIcon,
        permission: "campaigns.manage",
        available: true,
        keywords: ["script", "questions", "formulaire", "concepteur"],
      },
    ],
  },
  {
    label: "Administration",
    items: [
      {
        label: "Utilisateurs",
        href: "/administration/utilisateurs",
        icon: UsersIcon,
        permission: "users.view",
        available: true,
      },
      {
        label: "Équipes",
        href: "/administration/equipes",
        icon: NetworkIcon,
        permission: "teams.manage",
        available: true,
        keywords: ["files", "superviseur", "membres"],
      },
      {
        label: "Catégories",
        href: "/administration/categories",
        icon: FolderTreeIcon,
        permission: "categories.manage",
        available: true,
        keywords: ["classement", "plaintes"],
      },
      {
        label: "Rôles et permissions",
        href: "/administration/roles",
        icon: ShieldIcon,
        permission: "roles.view",
        available: true,
      },
      {
        label: "Journal d'audit",
        href: "/administration/audit",
        icon: ScrollTextIcon,
        permission: "audit.view",
        available: true,
      },
      {
        label: "Supervision",
        href: "/administration/supervision",
        icon: ActivityIcon,
        permission: "system.monitor",
        available: true,
        keywords: ["santé", "sauvegardes", "métriques", "monitoring", "logs"],
      },
      {
        label: "Paramètres",
        href: "/administration/parametres",
        icon: SettingsIcon,
        permission: "settings.view",
        available: true,
      },
    ],
  },
  {
    label: "Aide",
    items: [
      {
        label: "Guides vidéo",
        href: "/guide",
        icon: CirclePlayIcon,
        available: true,
        keywords: ["aide", "tutoriel", "vidéo", "formation", "comment faire", "prise en main"],
      },
    ],
  },
];

export const ACCOUNT_LINKS: NavItem[] = [
  {
    label: "Sécurité du compte",
    href: "/securite/compte",
    icon: KeyRoundIcon,
    available: true,
    keywords: ["mot de passe", "sessions", "appareils", "déconnexion"],
  },
  {
    label: "Double authentification",
    href: "/securite/double-authentification",
    icon: ShieldCheckIcon,
    available: true,
    keywords: ["2fa", "sécurité", "code"],
  },
];

export function visibleNavigation(user: Pick<CurrentUser, "permissions"> | null | undefined): NavGroup[] {
  return NAVIGATION.map((group) => ({
    ...group,
    items: group.items.filter((item) => item.available && (!item.permission || can(user, item.permission))),
  })).filter((group) => group.items.length > 0);
}

export function isActive(pathname: string, href: string): boolean {
  return href === "/" ? pathname === "/" : pathname === href || pathname.startsWith(`${href}/`);
}

/**
 * Entrée active = la correspondance la PLUS PRÉCISE : sur « /tickets/nouveau », seule
 * « Nouveau ticket » est active, pas aussi « Tickets ».
 */
export function activeHref(pathname: string, hrefs: readonly string[]): string | null {
  return hrefs.filter((href) => isActive(pathname, href)).sort((a, b) => b.length - a.length)[0] ?? null;
}

/** Écran de travail des agents de première ligne : l'appel entrant, sans détour. */
export const AGENT_WORKSPACE = "/tickets/nouveau";

/**
 * Page d'atterrissage selon le profil. Un agent de première ligne (crée des tickets, sans
 * fonction d'encadrement ni d'administration) arrive directement sur « Nouveau ticket » :
 * l'action la plus fréquente, sans écran intermédiaire. Les autres profils gardent l'accueil.
 * Décidé sur les permissions (et non le nom du rôle) : valable pour des rôles personnalisés.
 */
export function landingPath(user: Pick<CurrentUser, "permissions"> | null | undefined): string {
  const frontLine = can(user, "tickets.create") && !can(user, "tickets.assign") && !can(user, "users.view");

  return frontLine ? AGENT_WORKSPACE : "/";
}
