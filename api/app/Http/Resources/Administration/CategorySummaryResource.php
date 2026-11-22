<?php

namespace App\Http\Resources\Administration;

use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Référence courte d'une catégorie (rattachements équipes ↔ catégories, US-3.1).
 *
 * @mixin TicketCategory
 */
class CategorySummaryResource extends JsonResource
{
    /**
     * @return array{id: string, name: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
        ];
    }
}
