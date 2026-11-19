import {
  HomeIcon,
  type LucideIcon,
  ScrollTextIcon,
  SettingsIcon,
  ShieldCheckIcon,
  ShieldIcon,
  TicketIcon,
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
    items: [{ label: "Accueil", href: "/", icon: HomeIcon, available: true, keywords: ["tableau de bord"] }],
  },
  {
    label: "Relation client",
    items: [
      {
        label: "Tickets",
        href: "/tickets",
        icon: TicketIcon,
        available: false,
        keywords: ["plaintes", "réclamations"],
      },
      { label: "Clients", href: "/clients", icon: UsersRoundIcon, available: false },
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
        available: false,
      },
      {
        label: "Rôles et permissions",
        href: "/administration/roles",
        icon: ShieldIcon,
        permission: "roles.view",
        available: false,
      },
      {
        label: "Journal d'audit",
        href: "/administration/audit",
        icon: ScrollTextIcon,
        permission: "audit.view",
        available: false,
      },
      {
        label: "Paramètres",
        href: "/administration/parametres",
        icon: SettingsIcon,
        permission: "settings.view",
        available: false,
      },
    ],
  },
];

export const ACCOUNT_LINKS: NavItem[] = [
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
