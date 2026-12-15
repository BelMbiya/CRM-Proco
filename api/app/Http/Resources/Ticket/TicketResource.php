<?php

namespace App\Http\Resources\Ticket;

use App\Domain\Shared\HasLabel;
use App\Domain\Shared\PhoneNumber;
use App\Domain\Sla\SlaSnapshot;
use App\Models\Ticket;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Résumé d'un ticket (ligne de la file). La fiche complète est TicketDetailResource.
 *
 * Représentation d'un ticket. Les énumérations sont exposées en { value, label } : le front
 * affiche le libellé français sans dupliquer la traduction ; seuls les ULID sortent (jamais l'id).
 *
 * Relations attendues (chargées par l'appelant, aucune requête N+1) :
 * customer.primaryPhone, category.parent, team, assignee, creator.
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'reference' => $this->reference,
            'subject' => $this->subject,
            'status' => self::enum($this->status),
            'priority' => self::enum($this->priority),
            'channel' => self::enum($this->channel),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->ulid,
                'name' => $this->category->name,
                'parent' => $this->category->parent === null ? null : [
                    'id' => $this->category->parent->ulid,
                    'name' => $this->category->parent->name,
                ],
            ]),
            'team' => $this->whenLoaded('team', fn () => ['id' => $this->team->ulid, 'name' => $this->team->name]),
            'assignee' => $this->whenLoaded('assignee', fn () => self::user($this->assignee)),
            'created_by' => $this->whenLoaded('creator', fn () => self::user($this->creator)),
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->ulid,
                'name' => $this->customer->name,
                'phone' => $this->customer->primaryPhone?->phone,
                'phone_display' => $this->customer->primaryPhone === null
                    ? null
                    : PhoneNumber::fromE164($this->customer->primaryPhone->phone)->international(),
            ]),
            'version' => $this->version,
            'reopened_count' => $this->reopened_count,
            'status_changed_at' => $this->status_changed_at,
            'first_response_at' => $this->first_response_at,
            'resolved_at' => $this->resolved_at,
            'closed_at' => $this->closed_at,
            'sla' => SlaSnapshot::for($this->resource, CarbonImmutable::now()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array{value: string, label: string}
     */
    public static function enum(BackedEnum&HasLabel $value): array
    {
        return ['value' => (string) $value->value, 'label' => $value->label()];
    }

    /**
     * @return array{id: string, name: string, username: string}|null
     */
    protected static function user(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->ulid, 'name' => $user->name, 'username' => $user->username];
    }
}
