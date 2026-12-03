<?php

namespace App\Actions\Tickets;

use App\Data\Tickets\CreateTicketData;
use App\Data\Tickets\CreateTicketResult;
use App\Domain\Ticket\TicketStatus;
use App\Events\TicketChanged;
use App\Exceptions\Http\ProblemException;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\SlaPolicy;
use App\Services\Tickets\TicketReferenceGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Crée un ticket : référence atomique, premier jalon de l'historique des statuts, audit.
 * Le tout dans UNE transaction : un échec n'attribue aucune référence et ne laisse aucune trace partielle.
 *
 * Idempotence : la clé est unique par auteur en base. Deux requêtes rejouées simultanément
 * → la seconde viole l'index, sa transaction est annulée, et elle renvoie le ticket de la première.
 */
class CreateTicket
{
    public function __construct(
        private readonly TicketReferenceGenerator $references,
        private readonly AuditLogger $audit,
        private readonly SlaPolicy $sla,
    ) {}

    public function handle(User $actor, CreateTicketData $data): CreateTicketResult
    {
        $replay = $this->replay($actor, $data);

        if ($replay !== null) {
            return $replay;
        }

        try {
            return new CreateTicketResult($this->create($actor, $data), replayed: false);
        } catch (UniqueConstraintViolationException $e) {
            return $this->replay($actor, $data) ?? throw $e;
        }
    }

    private function create(User $actor, CreateTicketData $data): Ticket
    {
        return DB::transaction(function () use ($actor, $data): Ticket {
            $now = now();

            $ticket = new Ticket([
                'customer_id' => $data->customer->id,
                'category_id' => $data->category->id,
                'team_id' => $data->team->id,
                'channel' => $data->channel,
                'priority' => $data->priority,
                'subject' => $data->subject,
                'description' => $data->description,
                'status' => TicketStatus::New,
                'status_changed_at' => $now,
                'idempotency_key' => $data->idempotencyKey,
                'idempotency_fingerprint' => $data->idempotencyKey === null ? null : $data->fingerprint(),
            ]);
            $ticket->created_by = $actor->id;
            $ticket->reference = $this->references->allocate((int) $now->year);
            $ticket->created_at = $now;
            $ticket->first_response_at = $data->channel->isLiveConversation() ? $now : null;
            $this->sla->schedule($ticket, $now->toImmutable());
            $ticket->save();

            TicketStatusHistory::query()->create([
                'ticket_id' => $ticket->id,
                'from_status' => null,
                'to_status' => TicketStatus::New,
                'actor_id' => $actor->id,
                'created_at' => $now,
            ]);

            $this->audit->record('ticket.created', target: $ticket, actor: $actor, metadata: ['reference' => $ticket->reference]);

            TicketChanged::dispatch($ticket, 'created', $actor);

            return $ticket;
        });
    }

    private function replay(User $actor, CreateTicketData $data): ?CreateTicketResult
    {
        if ($data->idempotencyKey === null) {
            return null;
        }

        $existing = Ticket::query()
            ->where('created_by', $actor->id)
            ->where('idempotency_key', $data->idempotencyKey)
            ->first();

        if ($existing === null) {
            return null;
        }

        if (! hash_equals((string) $existing->idempotency_fingerprint, $data->fingerprint())) {
            throw new ProblemException(
                422,
                'idempotency-key-reused',
                'Clé d\'idempotence déjà utilisée.',
                'Cette clé a déjà servi pour une autre demande. Générez une nouvelle clé pour chaque nouveau ticket.',
            );
        }

        return new CreateTicketResult($existing, replayed: true);
    }
}
