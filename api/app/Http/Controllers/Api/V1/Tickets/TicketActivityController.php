<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Actions\Tickets\AddTicketComment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketCommentRequest;
use App\Http\Resources\Ticket\TicketCommentResource;
use App\Models\Ticket;
use App\Queries\Tickets\TicketTimeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TicketActivityController extends Controller
{
    /**
     * Ajouter un commentaire public ou une note interne (`is_internal`).
     */
    public function comment(StoreTicketCommentRequest $request, AddTicketComment $addComment): TicketCommentResource
    {
        $comment = $addComment->handle($request->actor(), $request->ticket(), $request->body(), $request->internal());

        return new TicketCommentResource($comment->load('author'));
    }

    /**
     * Chronologie complète : création, assignations, statuts (motifs, durées), commentaires.
     */
    public function timeline(Ticket $ticket, TicketTimeline $timeline): JsonResponse
    {
        Gate::authorize('view', $ticket);

        return response()->json(['data' => $timeline->for($ticket)]);
    }
}
