<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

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
}
