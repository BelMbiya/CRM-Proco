<?php

namespace App\Http\Resources\Ticket;

use App\Models\TicketExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * État d'un export. Le chemin du fichier n'est jamais exposé (téléchargement par la route contrôlée).
 *
 * @property TicketExport $resource
 */
class TicketExportResource extends JsonResource
{
    private int $httpStatus = 200;

    /** 201 = fichier prêt, 202 = préparation en arrière-plan. */
    public function withStatus(int $httpStatus): static
    {
        $this->httpStatus = $httpStatus;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->ulid,
            'status' => $this->resource->status,
            'row_count' => $this->resource->row_count,
            'error' => $this->resource->error,
            'created_at' => $this->resource->created_at,
            'expires_at' => $this->resource->expires_at,
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode($this->httpStatus);
    }
}
