"use client";

import { KeyRoundIcon, LogOutIcon, MailIcon, UserCheckIcon, UserXIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { isApiError } from "@/lib/api/errors";
import { cn } from "@/lib/utils";

import { useResendInvitation, useResetUserPassword, useRevokeUserSessions, useSetUserActive } from "../api";
import { type ManagedUser, invitationDelivery } from "../model";

import { type TemporaryCredentials, TemporaryPasswordReveal } from "./temporary-password-reveal";

const DELIVERY_TONE = {
  neutral: "text-foreground",
  success: "text-success",
  warning: "text-warning-foreground dark:text-warning",
  danger: "text-destructive",
} as const;

function reportError(error: unknown) {
  toast.error(isApiError(error) ? error.message : "Une erreur inattendue est survenue.");
}

function Row({ title, description, action }: { title: string; description: React.ReactNode; action: React.ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-4 py-4 first:pt-0 last:pb-0">
      <div className="grid max-w-md gap-0.5">
        <span className="font-medium">{title}</span>
        <span className="text-muted-foreground">{description}</span>
      </div>
      {action}
    </div>
  );
}

/**
 * Actions sur l'accès d'un compte, chacune confirmée. Les boutons absents reflètent les droits
 * de l'utilisateur connecté ; l'API refuse de toute façon ce qui n'est pas permis.
 */
export function UserAccessCard({
  user,
  canDeactivate,
  canResend,
  canRevokeSessions,
  canResetPassword,
}: {
  user: ManagedUser;
  canDeactivate: boolean;
  canResend: boolean;
  canRevokeSessions: boolean;
  /** Émettre un mot de passe temporaire (jamais pour soi-même). */
  canResetPassword: boolean;
}) {
  const setActive = useSetUserActive(user.id);
  const resend = useResendInvitation(user.id);
  const delivery = invitationDelivery(user.invitation);
  const revoke = useRevokeUserSessions(user.id);
  const reset = useResetUserPassword(user.id);
  const [issued, setIssued] = useState<TemporaryCredentials | null>(null);

  const run = (action: () => Promise<unknown>, success: string) => async () => {
    try {
      await action();
      toast.success(success);
    } catch (error) {
      reportError(error);
      throw error;
    }
  };

  if (!canDeactivate && !(canResend && user.invitation_pending) && !canRevokeSessions && !canResetPassword) return null;

  return (
    <Card>
      <CardHeader>
        <CardTitle>Accès</CardTitle>
        <CardDescription>Ces actions sont enregistrées dans le journal d&apos;audit.</CardDescription>
      </CardHeader>
      <CardContent className="divide-y">
        {canResend && user.invitation_pending && user.is_active && (
          <Row
            title="Invitation en attente"
            description={
              <>
                {delivery && (
                  <span className={cn("block font-medium", DELIVERY_TONE[delivery.tone])}>{delivery.text}</span>
                )}
                Renvoyer émet un nouveau lien valable 48 heures ; l&apos;ancien devient inutilisable.
              </>
            }
            action={
              <Button
                variant="outline"
                disabled={resend.isPending}
                onClick={() => void run(() => resend.mutateAsync(), "Invitation renvoyée.")().catch(() => undefined)}
              >
                <MailIcon data-icon="inline-start" />
                Renvoyer l&apos;invitation
              </Button>
            }
          />
        )}

        {canResetPassword && user.is_active && (
          <Row
            title="Mot de passe"
            description={
              user.must_change_password
                ? "Mot de passe temporaire pas encore changé. Réinitialisez-le s'il a été perdu ou s'il a expiré."
                : "Génère un mot de passe temporaire à changer à la prochaine connexion ; les sessions ouvertes sont fermées."
            }
            action={
              <ConfirmDialog
                trigger={
                  <Button variant="outline">
                    <KeyRoundIcon data-icon="inline-start" />
                    Réinitialiser le mot de passe
                  </Button>
                }
                title={`Réinitialiser le mot de passe de ${user.name} ?`}
                description="Son mot de passe actuel cessera de fonctionner et ses sessions seront fermées. Un mot de passe temporaire vous sera montré une seule fois."
                confirmLabel="Réinitialiser"
                onConfirm={async () => {
                  try {
                    const { temporary } = await reset.mutateAsync();
                    setIssued({
                      login: user.username,
                      password: temporary.temporary_password,
                      expiresAt: temporary.temporary_password_expires_at,
                    });
                  } catch (error) {
                    reportError(error);
                    throw error;
                  }
                }}
              />
            }
          />
        )}

        {canRevokeSessions && (
          <Row
            title="Sessions ouvertes"
            description="Déconnecte immédiatement ce collaborateur sur tous ses appareils (poste partagé, appareil perdu)."
            action={
              <ConfirmDialog
                trigger={
                  <Button variant="outline">
                    <LogOutIcon data-icon="inline-start" />
                    Fermer toutes les sessions
                  </Button>
                }
                title={`Fermer les sessions de ${user.name} ?`}
                description="Il devra se reconnecter sur chacun de ses appareils."
                confirmLabel="Fermer les sessions"
                onConfirm={run(() => revoke.mutateAsync(), "Sessions fermées.")}
              />
            }
          />
        )}

        {canDeactivate && (
          <>
            <Row
              title={user.is_active ? "Désactiver le compte" : "Réactiver le compte"}
              description={
                user.is_active
                  ? "Le compte ne peut plus se connecter et ses sessions sont fermées. Son historique est conservé."
                  : "Le collaborateur pourra de nouveau se connecter."
              }
              action={
                <ConfirmDialog
                  trigger={
                    <Button variant={user.is_active ? "destructive" : "outline"}>
                      {user.is_active ? (
                        <UserXIcon data-icon="inline-start" />
                      ) : (
                        <UserCheckIcon data-icon="inline-start" />
                      )}
                      {user.is_active ? "Désactiver" : "Réactiver"}
                    </Button>
                  }
                  title={user.is_active ? `Désactiver ${user.name} ?` : `Réactiver ${user.name} ?`}
                  description={
                    user.is_active
                      ? "Le collaborateur sera déconnecté immédiatement et ne pourra plus se connecter."
                      : "Le collaborateur retrouvera l'accès avec son rôle actuel."
                  }
                  confirmLabel={user.is_active ? "Désactiver" : "Réactiver"}
                  destructive={user.is_active}
                  onConfirm={run(
                    () => setActive.mutateAsync(!user.is_active),
                    user.is_active ? "Compte désactivé." : "Compte réactivé.",
                  )}
                />
              }
            />
          </>
        )}
      </CardContent>
      <Dialog open={issued !== null} onOpenChange={(open) => !open && setIssued(null)}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Nouveau mot de passe temporaire</DialogTitle>
            <DialogDescription>Communiquez-le à {user.name}.</DialogDescription>
          </DialogHeader>
          {issued && <TemporaryPasswordReveal credentials={issued} />}
          <DialogFooter>
            <Button onClick={() => setIssued(null)}>J&apos;ai noté le mot de passe</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </Card>
  );
}
