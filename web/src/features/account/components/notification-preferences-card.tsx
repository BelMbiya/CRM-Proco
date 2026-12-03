"use client";

import { useQuery } from "@tanstack/react-query";
import { BellIcon } from "lucide-react";
import { toast } from "sonner";

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { meQuery } from "@/features/auth/api";
import { useUpdateNotificationPreferences } from "@/features/notifications/api";

/** Préférences de notification (US-2.3) : l'application toujours, l'e-mail au choix pour les alertes SLA. */
export function NotificationPreferencesCard() {
  const { data: user } = useQuery(meQuery);
  const update = useUpdateNotificationPreferences();

  if (!user) return null;

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <BellIcon className="size-4 text-muted-foreground" aria-hidden />
          Notifications
        </CardTitle>
        <CardDescription>
          Les assignations, commentaires et alertes apparaissent toujours dans la cloche de l&apos;application.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <div className="flex items-start gap-3">
          <Checkbox
            id="pref-sla-email"
            checked={user.notification_preferences.sla_email}
            disabled={update.isPending}
            onCheckedChange={(checked) =>
              update.mutate(
                { sla_email: checked === true },
                {
                  onSuccess: () => toast.success("Préférence enregistrée."),
                  onError: () => toast.error("Enregistrement impossible."),
                },
              )
            }
          />
          <Label htmlFor="pref-sla-email" className="grid gap-0.5 font-normal">
            <span className="font-medium">Recevoir aussi par e-mail les alertes de délai (SLA)</span>
            <span className="text-muted-foreground">
              Approche et dépassement des délais sur vos tickets et ceux de votre équipe.
            </span>
          </Label>
        </div>
      </CardContent>
    </Card>
  );
}
