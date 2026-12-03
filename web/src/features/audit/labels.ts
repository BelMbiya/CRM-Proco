/**
 * Libellés lisibles des actions du journal d'audit (clé technique → phrase pour un humain).
 * Une action inconnue reste affichée telle quelle : rien n'est jamais masqué.
 */
export type AuditTone = "neutral" | "success" | "warning" | "danger";

const LABELS: Record<string, { label: string; tone: AuditTone }> = {
  "auth.login.succeeded": { label: "Connexion", tone: "success" },
  "auth.login.failed": { label: "Échec de connexion", tone: "warning" },
  "auth.logout": { label: "Déconnexion", tone: "neutral" },
  "auth.password.changed": { label: "Mot de passe modifié", tone: "neutral" },
  "auth.two_factor.enabled": { label: "Double authentification activée", tone: "success" },
  "auth.two_factor.disabled": { label: "Double authentification désactivée", tone: "warning" },
  "auth.two_factor.recovery_code_used": { label: "Code de récupération utilisé", tone: "warning" },
  "auth.session.revoked": { label: "Session fermée", tone: "neutral" },
  "auth.sessions.revoked_others": { label: "Autres sessions fermées", tone: "neutral" },
  "auth.password.initial-set": { label: "Mot de passe choisi (première connexion)", tone: "success" },
  "user.created": { label: "Utilisateur créé", tone: "neutral" },
  "user.password.reset": { label: "Mot de passe réinitialisé", tone: "warning" },
  "user.invited": { label: "Utilisateur invité", tone: "neutral" },
  "user.invitation.resent": { label: "Invitation renvoyée", tone: "neutral" },
  "user.invitation.accepted": { label: "Invitation acceptée", tone: "success" },
  "user.updated": { label: "Utilisateur modifié", tone: "neutral" },
  "user.activated": { label: "Compte réactivé", tone: "success" },
  "user.deactivated": { label: "Compte désactivé", tone: "danger" },
  "user.sessions.revoked": { label: "Sessions d'un utilisateur fermées", tone: "warning" },
  "user.super_admin_bootstrapped": { label: "Super administrateur créé (console)", tone: "warning" },
  "role.permissions.updated": { label: "Permissions d'un rôle modifiées", tone: "warning" },
  "settings.updated": { label: "Paramètres modifiés", tone: "neutral" },
  "settings.logo.updated": { label: "Logo modifié", tone: "neutral" },
  "settings.logo.removed": { label: "Logo retiré", tone: "neutral" },
  "security.access_denied": { label: "Accès refusé", tone: "danger" },
};

export function auditLabel(action: string): { label: string; tone: AuditTone } {
  return LABELS[action] ?? { label: action, tone: "neutral" };
}

/** Actions connues, pour le filtre de l'écran d'audit. */
export const KNOWN_AUDIT_ACTIONS = Object.keys(LABELS);
