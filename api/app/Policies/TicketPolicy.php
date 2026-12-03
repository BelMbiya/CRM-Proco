<?php

namespace App\Policies;

use App\Domain\Ticket\TicketStatus;
use App\Enums\Permission;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\TicketVisibility;
use Illuminate\Auth\Access\Response;

/**
 * Accès aux tickets. Toute action sur un ticket hors de la visibilité de l'utilisateur répond
 * 404 et non 403 : l'existence d'un ticket d'une autre équipe ne se devine pas (OWASP API1 — BOLA).
 * La visibilité est vérifiée AVANT la permission d'action, sur chaque méthode.
 */
class TicketPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::TicketsView->value);
    }

    public function view(User $actor, Ticket $ticket): Response
    {
        return $this->visibility($actor, $ticket) ?? Response::allow();
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::TicketsCreate->value);
    }

    /**
     * Exporter la file (dans les limites de sa visibilité).
     */
    public function export(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::TicketsView->value)
            && $actor->hasPermissionTo(Permission::TicketsExport->value);
    }

    /**
     * Orienter un ticket vers une autre équipe que la sienne (création ou réassignation).
     */
    public function route(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::TicketsAssign->value);
    }

    /**
     * Faire évoluer le statut : l'agent assigné, un superviseur (tickets.assign),
     * ou le créateur d'un ticket encore nouveau et non assigné (pour l'annuler).
     */
    public function transition(User $actor, Ticket $ticket): Response
    {
        return $this->visibility($actor, $ticket) ?? self::allowIf(
            $actor->hasPermissionTo(Permission::TicketsTransition->value) && (
                $ticket->assignee_id === $actor->id
                || $actor->hasPermissionTo(Permission::TicketsAssign->value)
                || ($ticket->status === TicketStatus::New && $ticket->assignee_id === null && $ticket->created_by === $actor->id)
            ),
        );
    }

    public function assign(User $actor, Ticket $ticket): Response
    {
        return $this->visibility($actor, $ticket)
            ?? self::allowIf($actor->hasPermissionTo(Permission::TicketsAssign->value));
    }

    /**
     * Prendre un ticket : uniquement dans la file de sa propre équipe.
     */
    public function claim(User $actor, Ticket $ticket): Response
    {
        return $this->visibility($actor, $ticket) ?? self::allowIf(
            $actor->hasPermissionTo(Permission::TicketsTransition->value)
            && $actor->team_id !== null
            && $ticket->team_id === $actor->team_id,
        );
    }

    public function comment(User $actor, Ticket $ticket): Response
    {
        return $this->visibility($actor, $ticket)
            ?? self::allowIf($actor->hasPermissionTo(Permission::TicketsComment->value));
    }

    private static function allowIf(bool $condition): Response
    {
        return $condition ? Response::allow() : Response::deny();
    }

    /**
     * null si le ticket est visible ; sinon le refus à renvoyer (403 sans droit de lecture, 404 hors périmètre).
     */
    private function visibility(User $actor, Ticket $ticket): ?Response
    {
        if (! $actor->hasPermissionTo(Permission::TicketsView->value)) {
            return Response::deny();
        }

        return TicketVisibility::allows($actor, $ticket) ? null : Response::denyAsNotFound();
    }
}
