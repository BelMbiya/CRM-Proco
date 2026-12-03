<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\TransitionTicket;
use App\Actions\Tickets\UpdateTicket;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\AssignTicketRequest;
use App\Http\Requests\Tickets\ClaimTicketRequest;
use App\Http\Requests\Tickets\TransitionTicketRequest;
use App\Http\Requests\Tickets\UpdateTicketRequest;
use App\Http\Resources\Ticket\TicketDetailResource;

/**
 * Actions qui changent l'état d'un ticket. Chacune exige la `version` lue par le client :
 * 412 si le ticket a changé entre-temps, 409 si l'action n'est pas permise dans l'état courant.
 */
class TicketWorkflowController extends Controller
{
    /**
     * Assigner / réorienter un ticket (superviseur).
     */
    public function assign(AssignTicketRequest $request, AssignTicket $assignTicket): TicketDetailResource
    {
        $ticket = $assignTicket->handle(
            $request->actor(),
            $request->ticket(),
            $request->assignee(),
            $request->expectedVersion(),
            $request->team(),
            $request->reason(),
        );

        return new TicketDetailResource($ticket->load(TicketController::RELATIONS));
    }

    /**
     * Prendre un ticket non assigné de sa file.
     */
    public function claim(ClaimTicketRequest $request, AssignTicket $assignTicket): TicketDetailResource
    {
        $ticket = $assignTicket->claim($request->actor(), $request->ticket(), $request->expectedVersion());

        return new TicketDetailResource($ticket->load(TicketController::RELATIONS));
    }

    /**
     * Reclassifier un ticket (priorité, catégorie, objet). Un changement de priorité recalcule les SLA.
     */
    public function update(UpdateTicketRequest $request, UpdateTicket $updateTicket): TicketDetailResource
    {
        $ticket = $updateTicket->handle($request->actor(), $request->ticket(), $request->changes(), $request->expectedVersion());

        return new TicketDetailResource($ticket->load(TicketController::RELATIONS));
    }

    /**
     * Faire évoluer le statut (`transition` parmi `allowed_transitions` de la fiche).
     */
    public function transition(TransitionTicketRequest $request, TransitionTicket $transitionTicket): TicketDetailResource
    {
        $ticket = $transitionTicket->handle(
            $request->actor(),
            $request->ticket(),
            $request->transition(),
            $request->expectedVersion(),
            $request->reason(),
        );

        return new TicketDetailResource($ticket->load(TicketController::RELATIONS));
    }
}
