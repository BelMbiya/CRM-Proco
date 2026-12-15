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
            /** @var 'file'|'customers' */
            'source' => $this->source,
            'file_name' => $this->original_name,
            /** @var 'pending'|'processing'|'done'|'failed' */
            'status' => $this->status,
            'total_rows' => $this->total_rows,
            'created_count' => $this->created_count,
            'duplicate_count' => $this->duplicate_count,
            'invalid_count' => $this->invalid_count,
            'recognized_count' => $this->recognized_count,
            /**
             * Numéros attribués par agent (colonne « Agent » ou option choisie).
             *
             * @var list<array{agent_id: string, name: string, count: int}>
             */
            'assigned' => $this->assignedReport(),
            'unassigned_count' => $this->unassigned_count,
            'errors' => $this->reportedErrors(),
            'created_at' => $this->created_at->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{agent_id: string, name: string, count: int}>
     */
    private function assignedReport(): array
    {
        // Ordre des clés fixé ici : PostgreSQL réordonne celles d'un jsonb.
        return array_map(fn (array $row): array => [
            'agent_id' => (string) $row['agent_id'],
            'name' => (string) $row['name'],
            'count' => (int) $row['count'],
        ], $this->assigned ?? []);
    }

    /**
     * @return list<array{line: int, reason: string}>
     */
    private function reportedErrors(): array
    {
        return $this->errors ?? [];
    }
}
