<?php

namespace App\Http\Resources\Campaigns;

use App\Domain\Shared\PhoneNumber;
use App\Models\CallAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un appel passé (une ligne du fichier Excel d'origine, en mieux : agent et durée certifiés).
 *
 * @mixin CallAttempt
 */
class CallAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $contact = $this->contact;
        $customer = $contact->customer;

        return [
            'id' => $this->ulid,
            'started_at' => $this->started_at->toIso8601String(),
            'ended_at' => $this->ended_at->toIso8601String(),
            'duration_seconds' => $this->duration_seconds,
            'outcome' => ['value' => $this->outcome->value, 'label' => $this->outcome->label()],
            'agent' => ['id' => $this->agent->ulid, 'name' => $this->agent->name],
            'contact' => [
                'id' => $contact->ulid,
                'phone' => $contact->phone,
                'phone_display' => PhoneNumber::fromE164($contact->phone)->international(),
                'name' => $contact->name,
            ],
            'customer' => $customer === null ? null : ['id' => $customer->ulid, 'name' => $customer->name, 'name_pending' => $customer->name_pending],
            /** Réponses « clé de question → valeur » (texte, nombre ou liste de clés de choix). */
            'answers' => $this->answersPayload(),
            'notes' => $this->notes,
            'callback_at' => $this->callback_at?->toIso8601String(),
            'ticket' => $this->ticket === null ? null : ['id' => $this->ticket->ulid, 'reference' => $this->ticket->reference],
        ];
    }

    /**
     * @return array<string, string|int|float|list<string>>
     */
    private function answersPayload(): array
    {
        /** @var array<string, string|int|float|list<string>> */
        return $this->answerMap();
    }
}
