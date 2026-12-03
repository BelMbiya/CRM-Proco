<?php

namespace App\Http\Resources\Customer;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            /** Nom provisoire (fiche créée après un appel sans nom) : à compléter. */
            'name_pending' => $this->name_pending,
            'email' => $this->email,
            'notes' => $this->notes,
            /** Code ISO 639 ; libellé dans la liste `customer_languages` de /v1/branding. */
            'preferred_language' => $this->preferred_language,
            'phones' => CustomerPhoneResource::collection($this->whenLoaded('phones')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
