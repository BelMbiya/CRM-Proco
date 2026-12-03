<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\Audit\AuditLogger;
use App\Services\Pv\TicketPv;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketPvController extends Controller
{
    /**
     * Tracer la génération du PV d'un ticket (le PDF est produit dans le navigateur). 404 hors périmètre.
     */
    public function __invoke(Request $request, Ticket $ticket, AuditLogger $audit): Response
    {
        Gate::authorize('view', $ticket);
        $audit->record('ticket.pv-generated', target: $ticket, actor: $request->user());

        return response()->noContent();
    }

    /**
     * PV d'un ticket en Excel (notes internes exclues, comme le PDF). 404 hors périmètre.
     */
    public function excel(Request $request, Ticket $ticket, TicketPv $pv, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('view', $ticket);
        $audit->record('ticket.pv-generated', target: $ticket, metadata: ['format' => 'xlsx'], actor: $request->user());

        return $pv->download($ticket->load(['customer.primaryPhone', 'category.parent', 'team', 'assignee', 'creator']));
    }
}
