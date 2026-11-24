<?php

namespace App\Http\Resources\Campaigns;

use App\Models\CampaignExport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CampaignExport
 */
class CampaignExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            /** @var 'pending'|'processing'|'ready'|'failed' */
            'status' => $this->status,
            'row_count' => $this->row_count,
            'error' => $this->error,
            'expires_at' => $this->expires_at->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
