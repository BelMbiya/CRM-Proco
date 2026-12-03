<?php

namespace App\Http\Resources\Ticket;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Collaborateur réduit au strict nécessaire (minimisation : ni e-mail ni identifiant interne).
 *
 * @mixin User
 */
class UserSummaryResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, username: string}
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->ulid, 'name' => $this->name, 'username' => $this->username];
    }
}
