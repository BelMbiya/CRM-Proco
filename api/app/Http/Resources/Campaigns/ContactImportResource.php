<?php

namespace App\Http\Resources\Campaigns;

use App\Models\ContactImport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Import d'une liste d'appels et son rapport (lignes créées, doublons, invalides, clients reconnus).
 *
 * @mixin ContactImport
 */
class ContactImportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'file_name' => $this->original_name,
            /** @var 'pending'|'processing'|'done'|'failed' */
            'status' => $this->status,
            'total_rows' => $this->total_rows,
            'created_count' => $this->created_count,
            'duplicate_count' => $this->duplicate_count,
            'invalid_count' => $this->invalid_count,
            'recognized_count' => $this->recognized_count,
            'errors' => $this->reportedErrors(),
            'created_at' => $this->created_at->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{line: int, reason: string}>
     */
    private function reportedErrors(): array
    {
        return $this->errors ?? [];
    }
}
