<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Actions\Tickets\AddTicketAttachment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketAttachmentRequest;
use App\Http\Resources\Ticket\TicketAttachmentResource;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentController extends Controller
{
    /**
     * Pièces jointes d'un ticket.
     */
    public function index(Ticket $ticket): AnonymousResourceCollection
    {
        Gate::authorize('view', $ticket);

        return TicketAttachmentResource::collection(
            $ticket->attachments()->with(['uploader', 'comment'])->orderBy('id')->get(),
        );
    }

    /**
     * Joindre un fichier (multipart, champ `file`, ≤ 10 Mo ; `comment_id` facultatif).
     *
     * Acceptés : PDF sans contenu actif, JPEG, PNG, WebP, Word (.docx) et Excel (.xlsx) sans macro.
     */
    public function store(StoreTicketAttachmentRequest $request, AddTicketAttachment $addAttachment): TicketAttachmentResource
    {
        $attachment = $addAttachment->handle(
            $request->actor(),
            $request->ticket(),
            $request->uploaded(),
            $request->inspection(),
            $request->comment(),
        );

        return new TicketAttachmentResource($attachment->load(['uploader', 'comment']));
    }

    /**
     * Télécharger une pièce jointe.
     *
     * Toujours servie en téléchargement (`Content-Disposition: attachment`), sans détection de type
     * par le navigateur (`nosniff`) et sous la CSP `sandbox` posée par SecurityHeaders : un fichier
     * ne s'exécute jamais dans l'origine de l'API. Chaque téléchargement est tracé dans l'audit.
     */
    public function download(Ticket $ticket, string $attachment, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('view', $ticket);

        // Recherche limitée à CE ticket : l'ULID d'une pièce d'un autre ticket répond 404.
        $file = $ticket->attachments()->where('ulid', strtolower($attachment))->firstOrFail();

        $audit->record('ticket.attachment.downloaded', target: $ticket, metadata: [
            'reference' => $ticket->reference,
            'attachment' => $file->ulid,
        ]);

        return Storage::disk(TicketAttachment::DISK)->download($file->stored_path, $file->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
