<?php

namespace App\Http\Resources\Ticket;

use App\Models\TicketComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le corps est renvoyé tel quel (texte brut) : c'est au front de l'afficher comme du texte,
 * jamais comme du HTML (aucun XSS stocké possible).
 *
 * @mixin TicketComment
 */
class TicketCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'body' => $this->body,
            'is_internal' => $this->is_internal,
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author->ulid,
                'name' => $this->author->name,
                'username' => $this->author->username,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
