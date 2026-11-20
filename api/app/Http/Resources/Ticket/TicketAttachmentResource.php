<?php

namespace App\Http\Resources\Ticket;

use App\Models\TicketAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Métadonnées d'une pièce jointe. Le chemin de stockage n'est jamais exposé ; le fichier se
 * télécharge uniquement par la route contrôlée (droits + audit).
 *
 * @mixin TicketAttachment
 */
class TicketAttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'sha256' => $this->sha256,
            'comment_id' => $this->comment?->ulid,
            'uploaded_by' => new UserSummaryResource($this->whenLoaded('uploader')),
            'created_at' => $this->created_at,
        ];
    }
}
