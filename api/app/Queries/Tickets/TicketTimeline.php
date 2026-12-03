<?php

namespace App\Queries\Tickets;

use App\Http\Resources\Ticket\TicketResource;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketEvent;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Chronologie d'un ticket (historique des opérations) : fusion ordonnée des quatre journaux
 * en ajout seul. Trois lectures indexées (ticket_id, id), auteurs chargés en lot.
 *
 * À instant égal, l'ordre suit la causalité : assignation → changement de statut qu'elle
 * provoque → commentaire.
 */
final class TicketTimeline
{
    private const RANK = ['assignment' => 0, 'status' => 1, 'update' => 2, 'comment' => 3, 'attachment' => 4, 'sla' => 5];

    /**
     * @return list<array{type: string, at: Carbon, actor: array<string, string>|null, data: array<string, mixed>}>
     */
    public function for(Ticket $ticket, bool $includeInternal = true): array
    {
        $events = [];

        foreach ($ticket->statusHistory()->with('actor')->orderBy('id')->get() as $entry) {
            /** @var TicketStatusHistory $entry */
            $events[] = $this->event('status', $entry->created_at, $entry->actor, [
                'from' => $entry->from_status === null ? null : TicketResource::enum($entry->from_status),
                'to' => TicketResource::enum($entry->to_status),
                'transition' => $entry->transition === null ? null : TicketResource::enum($entry->transition),
                'reason' => $entry->reason,
                'duration_seconds' => $entry->duration_seconds,
            ]);
        }

        $assignments = $ticket->assignments()
            ->with(['actor', 'fromAssignee', 'toAssignee', 'fromTeam', 'toTeam'])
            ->orderBy('id')
            ->get();

        foreach ($assignments as $entry) {
            /** @var TicketAssignment $entry */
            $events[] = $this->event('assignment', $entry->created_at, $entry->actor, [
                'from_assignee' => $this->user($entry->fromAssignee),
                'to_assignee' => $this->user($entry->toAssignee),
                'from_team' => $this->team($entry->fromTeam),
                'to_team' => $this->team($entry->toTeam),
                'reason' => $entry->reason,
            ]);
        }

        $comments = $ticket->comments()
            ->with('author')
            ->when(! $includeInternal, fn ($query) => $query->where('is_internal', false))
            ->orderBy('id')
            ->get();

        foreach ($comments as $entry) {
            /** @var TicketComment $entry */
            $events[] = $this->event('comment', $entry->created_at, $entry->author, [
                'id' => $entry->ulid,
                'body' => $entry->body,
                'is_internal' => $entry->is_internal,
            ]);
        }

        $attachments = $ticket->attachments()->with(['uploader', 'comment'])->orderBy('id')->get();

        foreach ($attachments as $entry) {
            /** @var TicketAttachment $entry */
            $events[] = $this->event('attachment', $entry->created_at, $entry->uploader, [
                'id' => $entry->ulid,
                'name' => $entry->original_name,
                'mime_type' => $entry->mime_type,
                'size' => $entry->size,
                'comment_id' => $entry->comment?->ulid,
            ]);
        }

        foreach ($ticket->events()->with('actor')->orderBy('id')->get() as $entry) {
            /** @var TicketEvent $entry */
            $events[] = $entry->type === TicketEvent::UPDATED
                ? $this->event('update', $entry->created_at, $entry->actor, ['changes' => $entry->data['changes'] ?? []])
                : $this->event('sla', $entry->created_at, null, [
                    'kind' => $entry->type === TicketEvent::SLA_BREACH ? 'breach' : 'warning',
                    'metric' => $entry->data['metric'] ?? 'resolution',
                ]);
        }

        // Tri stable : les entrées d'un même journal gardent l'ordre de leur id.
        usort($events, fn (array $a, array $b) => [$a['at']->getTimestamp(), self::RANK[$a['type']]]
            <=> [$b['at']->getTimestamp(), self::RANK[$b['type']]]);

        return $events;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, at: Carbon, actor: array<string, string>|null, data: array<string, mixed>}
     */
    private function event(string $type, Carbon $at, ?User $actor, array $data): array
    {
        return ['type' => $type, 'at' => $at, 'actor' => $this->user($actor), 'data' => $data];
    }

    /**
     * @return array{id: string, name: string, username: string}|null
     */
    private function user(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->ulid, 'name' => $user->name, 'username' => $user->username];
    }

    /**
     * @return array{id: string, name: string}|null
     */
    private function team(?Team $team): ?array
    {
        return $team === null ? null : ['id' => $team->ulid, 'name' => $team->name];
    }
}
