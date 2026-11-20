<?php

namespace App\Actions\Tickets;

use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\AttachmentInspector;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Verse une pièce (déjà inspectée) au dossier d'un ticket.
 *
 * Ordre : écriture du fichier sous un nom aléatoire, puis enregistrement en transaction.
 * Si l'enregistrement échoue, le fichier est supprimé : ni fichier orphelin, ni ligne sans fichier.
 */
class AddTicketAttachment
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{mime: string, extension: string}  $inspection
     */
    public function handle(User $actor, Ticket $ticket, UploadedFile $file, array $inspection, ?TicketComment $comment = null): TicketAttachment
    {
        $disk = Storage::disk(TicketAttachment::DISK);
        $path = sprintf('attachments/tickets/%s/%s.%s', $ticket->ulid, Str::random(40), $inspection['extension']);
        $contents = (string) file_get_contents($file->getPathname());

        $disk->put($path, $contents);

        try {
            return DB::transaction(function () use ($actor, $ticket, $file, $inspection, $comment, $path, $contents): TicketAttachment {
                $attachment = TicketAttachment::query()->create([
                    'ticket_id' => $ticket->id,
                    'comment_id' => $comment?->id,
                    'uploaded_by' => $actor->id,
                    'original_name' => AttachmentInspector::displayName($file->getClientOriginalName(), $inspection['extension']),
                    'stored_path' => $path,
                    'mime_type' => $inspection['mime'],
                    'size' => strlen($contents),
                    'sha256' => hash('sha256', $contents),
                ]);

                Ticket::query()->whereKey($ticket->id)->toBase()->update(['updated_at' => now()]);

                $this->audit->record('ticket.attachment.added', target: $ticket, actor: $actor, metadata: [
                    'reference' => $ticket->reference,
                    'attachment' => $attachment->ulid,
                    'sha256' => $attachment->sha256,
                ]);

                TicketChanged::dispatch($ticket, 'attachment', $actor);

                return $attachment;
            });
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
    }
}
