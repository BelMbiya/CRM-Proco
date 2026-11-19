<?php

namespace App\Http\Resources\Audit;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'action' => $this->action,
            // Présent seulement si l'acteur a été chargé (jamais de chargement paresseux → pas de N+1).
            'actor' => $this->whenLoaded('actor', fn () => $this->actor === null ? null : [
                'id' => $this->actor->ulid,
                'username' => $this->actor->username,
                'name' => $this->actor->name,
            ]),
            'target' => $this->target_type === null ? null : [
                'type' => $this->target_type,
                'id' => $this->target_id,
            ],
            'changes' => $this->changes,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
