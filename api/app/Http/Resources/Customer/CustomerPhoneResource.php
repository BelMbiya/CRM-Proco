<?php

namespace App\Http\Resources\Customer;

use App\Domain\Shared\PhoneNumber;
use App\Models\CustomerPhone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerPhone
 */
class CustomerPhoneResource extends JsonResource
{
    /**
     * @return array{number: string, display: string, is_primary: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->phone,
            'display' => PhoneNumber::fromE164($this->phone)->international(),
            'is_primary' => $this->is_primary,
        ];
    }
}
