<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Actions\Tickets\CreateTicket;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\IndexTicketsRequest;
use App\Http\Requests\Tickets\StoreTicketRequest;
use App\Http\Resources\Ticket\TicketDetailResource;
use App\Http\Resources\Ticket\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    /** Relations affichées par la fiche et la file (chargées en lot, sans N+1). */
    public const RELATIONS = ['customer.primaryPhone', 'category.parent', 'team', 'assignee', 'creator'];

    /**
     * File de tickets.
     *
     * Filtres : `filter[status]` (liste séparée par des virgules, ou `open`), `filter[priority]`,
     * `filter[category]` (sous-catégories comprises), `filter[team]`, `filter[assignee]` (`me`, `none`
     * ou ULID), `filter[customer]`, `filter[search]` (référence, objet ou téléphone),
     * `filter[created_from]` / `filter[created_to]` (AAAA-MM-JJ). Tri : `-created_at` (défaut) ou `created_at`.
     * Pagination par curseur (`meta.next_cursor`).
     */
    public function index(IndexTicketsRequest $request): AnonymousResourceCollection
    {
        return TicketResource::collection(
            $request->toQuery()->build()->cursorPaginate($request->perPage())->withQueryString(),
        );
    }

    /**
     * Créer un ticket.
     *
     * En-tête `Idempotency-Key` recommandé : un renvoi avec la même clé renvoie le même ticket (200,
     * `Idempotent-Replayed: true`) au lieu d'en créer un second.
     */
    public function store(StoreTicketRequest $request, CreateTicket $createTicket): TicketDetailResource
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $createTicket->handle($actor, $request->toData());

        return (new TicketDetailResource($result->ticket->load(self::RELATIONS)))->created($result->replayed);
    }

    /**
     * Afficher un ticket.
     */
    public function show(Ticket $ticket): TicketDetailResource
    {
        Gate::authorize('view', $ticket);

        return new TicketDetailResource($ticket->load(self::RELATIONS));
    }
}
