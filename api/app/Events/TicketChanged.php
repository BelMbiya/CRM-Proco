<?php

namespace App\Events;

use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * « Ce ticket a changé » (US-2.4), diffusé APRÈS commit, en file « high » (fanout hors requête).
 *
 * Message minimal : identifiants, type d'action, auteur, version. Les écrans abonnés relisent
 * la donnée par l'API — jamais de contenu métier dans le WebSocket.
 */
class TicketChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public string $broadcastQueue = 'high';

    /** Instantané pris à l'émission : le job de diffusion ne relit pas un ticket déjà modifié. */
    public readonly string $ticketUlid;

    public readonly int $version;

    public readonly ?string $actorId;

    public readonly ?string $actorName;

    /** @var list<string> */
    private readonly array $channelNames;

    public function __construct(
        Ticket $ticket,
        /** created | updated | assigned | transitioned | commented | attachment */
        public readonly string $action,
        ?User $actor,
    ) {
        $this->actorId = $actor?->ulid;
        $this->actorName = $actor?->name;
        $this->ticketUlid = $ticket->ulid;
        $this->version = $ticket->version;

        $teamUlid = Team::query()->whereKey($ticket->team_id)->value('ulid');
        $people = User::query()
            ->whereKey(array_filter([$ticket->assignee_id, $ticket->created_by]))
            ->pluck('ulid')
            ->all();

        $this->channelNames = array_values(array_unique(array_filter([
            $teamUlid !== null ? "teams.{$teamUlid}" : null,
            'tickets',
            ...array_map(fn (string $ulid) => "users.{$ulid}", $people),
        ])));
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channelNames);
    }

    public function broadcastAs(): string
    {
        return 'ticket.changed';
    }

    /**
     * @return array{ticket: string, action: string, actor: array{id: string, name: string}|null, version: int}
     */
    public function broadcastWith(): array
    {
        return [
            'ticket' => $this->ticketUlid,
            'action' => $this->action,
            'actor' => $this->actorId === null ? null : ['id' => $this->actorId, 'name' => (string) $this->actorName],
            'version' => $this->version,
        ];
    }
}
