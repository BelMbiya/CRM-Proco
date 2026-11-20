<?php

namespace App\Listeners\Users;

use App\Models\UserInvitation;
use App\Notifications\UserInvitationNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Observer : l'e-mail d'invitation a été remis au transport → l'invitation passe à « envoyée ».
 * La notification ne connaît pas ce suivi ; le suivi ne connaît pas le transport (SMTP, SES…).
 */
class MarkInvitationMailed
{
    public function handle(NotificationSent $event): void
    {
        if (! $event->notification instanceof UserInvitationNotification || $event->channel !== 'mail') {
            return;
        }

        // isset() : une notification mise en file avant l'ajout du suivi n'a pas cette propriété.
        $invitationId = isset($event->notification->invitationId) ? $event->notification->invitationId : null;

        if ($invitationId === null) {
            return;
        }

        // Le suivi ne doit JAMAIS faire échouer la livraison : un échec ici relancerait le job
        // et enverrait l'e-mail une seconde fois.
        try {
            UserInvitation::query()->whereKey($invitationId)->update(['mail_status' => 'sent', 'mailed_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('Suivi d\'envoi d\'invitation non mis à jour.', ['invitation' => $invitationId, 'exception' => $e]);
        }
    }
}
