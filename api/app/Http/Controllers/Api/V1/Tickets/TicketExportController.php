<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Exceptions\Http\ProblemException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketExportRequest;
use App\Http\Resources\Ticket\TicketExportResource;
use App\Jobs\GenerateTicketExport;
use App\Models\TicketExport;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\TicketExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports Excel de la file. Jusqu'à `crm.tickets.export_sync_limit` lignes : fichier prêt dans la
 * réponse (201). Au-delà : préparé en arrière-plan (202), à suivre par `GET /ticket-exports/{id}`.
 * Dans les deux cas le fichier est privé, réservé à son auteur et expire après 24 h.
 */
class TicketExportController extends Controller
{
    /**
     * Demander un export de la file telle que filtrée.
     */
    public function store(StoreTicketExportRequest $request, TicketExporter $exporter): TicketExportResource
    {
        // Construit (et valide) la requête AVANT d'enregistrer la demande : filtre invalide → 400.
        $rows = $request->toQuery()->build()->toBase()->getCountForPagination();

        /** @var User $user */
        $user = $request->user();

        $export = TicketExport::query()->create([
            'user_id' => $user->id,
            'filters' => $request->filters(),
            'sort' => $request->sort(),
            'expires_at' => now()->addHours((int) config('crm.tickets.export_ttl_hours', 24)),
        ]);

        if ($rows <= (int) config('crm.tickets.export_sync_limit', 2000)) {
            $exporter->write($export->setRelation('user', $user));

            return (new TicketExportResource($export->refresh()))->withStatus(201);
        }

        GenerateTicketExport::dispatch($export->id);

        return (new TicketExportResource($export))->withStatus(202);
    }

    /**
     * État d'un export (pour suivre une préparation en arrière-plan).
     */
    public function show(Request $request, string $export): TicketExportResource
    {
        return new TicketExportResource($this->ownExport($request, $export));
    }

    /**
     * Télécharger le fichier : 409 s'il n'est pas prêt, 410 s'il a expiré.
     */
    public function download(Request $request, string $export, AuditLogger $audit): StreamedResponse
    {
        $file = $this->ownExport($request, $export);

        if ($file->status !== TicketExport::READY || $file->path === null) {
            throw new ProblemException(409, 'export-not-ready', 'Export pas encore prêt.', 'Le fichier est en cours de préparation.');
        }

        if (! $file->isDownloadable()) {
            throw new ProblemException(410, 'export-expired', 'Export expiré.', 'Ce lien a expiré : relancez l\'export.');
        }

        $audit->record('ticket.export.downloaded', metadata: ['export' => $file->ulid, 'rows' => $file->row_count]);

        return Storage::disk(TicketExport::DISK)->download(
            $file->path,
            sprintf('tickets-%s.xlsx', $file->created_at->format('Y-m-d-His')),
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    /**
     * Un export n'existe que pour son auteur : celui d'un autre répond 404 (aucune énumération).
     */
    private function ownExport(Request $request, string $ulid): TicketExport
    {
        /** @var User $user */
        $user = $request->user();

        return TicketExport::query()
            ->where('ulid', strtolower($ulid))
            ->where('user_id', $user->id)
            ->firstOrFail();
    }
}
