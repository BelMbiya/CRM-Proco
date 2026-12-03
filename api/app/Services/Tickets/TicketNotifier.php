<?php

namespace App\Services\Tickets;

use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Tickets\SlaAlertNotification;
use App\Notifications\Tickets\TicketActivityNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Point unique de décision « qui prévenir de quoi » (Mediator) : les Actions signalent ce qui
 * s'est passé, le notificateur choisit les destinataires. Règle commune : on ne se notifie
 * jamais soi-même, ni un compte désactivé.
 */
class TicketNotifier
{
    public function assigned(Ticket $ticket, User $actor): void
    {
        $this->activity($ticket, 'assigned', $actor);
    }

    /**
     * Réponse ou note interne d'un collègue : l'assigné est prévenu dans les deux cas.
     */
    public function commented(Ticket $ticket, User $actor, bool $internal = false): void
    {
        $this->activity($ticket, 'commented', $actor, ['internal' => $internal]);
    }

    public function reopened(Ticket $ticket, User $actor): void
    {
        $this->activity($ticket, 'reopened', $actor);
    }

    /**
     * Approche : l'assigné, à défaut le superviseur de l'équipe. Dépassement : les deux.
     */
    public function slaAlert(Ticket $ticket, string $kind, string $metric): void
    {
        $assignee = $ticket->assignee_id !== null ? User::query()->whereKey($ticket->assignee_id)->first() : null;
        $supervisor = $this->supervisorOf($ticket);

        $recipients = $kind === 'breach' || $assignee === null ? [$assignee, $supervisor] : [$assignee];

        $this->send($recipients, new SlaAlertNotification($ticket, $kind, $metric));
    }

    /**
     * @param  array<string, scalar>  $details
     */
    private function activity(Ticket $ticket, string $kind, User $actor, array $details = []): void
    {
        if ($ticket->assignee_id === null || $ticket->assignee_id === $actor->id) {
            return;
        }

        $this->send([User::query()->whereKey($ticket->assignee_id)->first()], new TicketActivityNotification($ticket, $kind, $actor->name, $details));
    }

    private function supervisorOf(Ticket $ticket): ?User
    {
        $supervisorId = Team::query()->whereKey($ticket->team_id)->value('supervisor_id');

        return $supervisorId === null ? null : User::query()->whereKey($supervisorId)->first();
    }

    /**
     * @param  list<User|null>  $recipients
     */
    private function send(array $recipients, object $notification): void
    {
        $unique = collect($recipients)
            ->filter(fn (?User $user) => $user !== null && $user->is_active)
            ->unique('id')
            ->values();

        if ($unique->isNotEmpty()) {
            Notification::send($unique, $notification);
        }
    }
}
