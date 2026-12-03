<?php

namespace App\Actions\Tickets;

use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Tickets\TicketNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute un commentaire public ou une note interne.
 *
 * Pas de verrou ni de contrôle de version : un commentaire ne modifie pas l'état du ticket
 * et ne doit jamais échouer parce qu'un collègue vient de changer le statut.
 * La « première réponse » est posée par une mise à jour conditionnelle atomique
 * (`WHERE first_response_at IS NULL`) : sous concurrence, seule la toute première l'emporte.
 */
class AddTicketComment
{
    public function __construct(private readonly TicketNotifier $notifier) {}

    public function handle(User $author, Ticket $ticket, string $body, bool $internal): TicketComment
    {
        return DB::transaction(function () use ($author, $ticket, $body, $internal): TicketComment {
            $now = now();

            $comment = TicketComment::query()->create([
                'ticket_id' => $ticket->id,
                'author_id' => $author->id,
                'body' => $body,
                'is_internal' => $internal,
                'created_at' => $now,
            ]);

            Ticket::query()->whereKey($ticket->id)->toBase()->update(['updated_at' => $now]);

            if (! $internal) {
                Ticket::query()->whereKey($ticket->id)->whereNull('first_response_at')->toBase()->update(['first_response_at' => $now]);
            }

            $this->notifier->commented($ticket, $author, $internal);
            TicketChanged::dispatch($ticket, 'commented', $author);

            return $comment;
        });
    }
}
