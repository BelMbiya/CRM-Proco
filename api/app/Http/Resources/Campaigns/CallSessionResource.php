<?php

namespace App\Http\Resources\Campaigns;

use App\Domain\Customer\CustomerLanguages;
use App\Domain\Shared\PhoneNumber;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\TicketVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tout ce dont l'agent a besoin pour l'appel, en une réponse : le numéro, le client reconnu et ses
 * dernières plaintes (celles qu'il a le droit de voir), le questionnaire figé et les valeurs des
 * variables du script.
 *
 * @property CampaignContact $resource
 */
class CallSessionResource extends JsonResource
{
    private const RECENT_TICKETS = 5;

    public function __construct(CampaignContact $contact, private readonly Campaign $campaign, private readonly User $agent)
    {
        parent::__construct($contact);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $contact = $this->resource;
        $customer = $contact->customer;
        $version = $this->campaign->questionnaireVersion;
        $phone = PhoneNumber::fromE164($contact->phone)->international();
        $language = CustomerLanguages::current()->label($customer?->preferred_language);

        return [
            'contact' => [
                'id' => $contact->ulid,
                'phone' => $contact->phone,
                'phone_display' => $phone,
                'name' => $contact->name,
                /** Numéro de cette tentative (1 = premier appel). */
                'attempt' => $contact->attempts + 1,
                'max_attempts' => $this->campaign->max_attempts,
                'is_callback' => $contact->callback_at !== null,
                'last_outcome' => $contact->last_outcome,
                'reserved_until' => $contact->reserved_until?->toIso8601String(),
            ],
            'customer' => $customer === null ? null : [
                'id' => $customer->ulid,
                'name' => $customer->name,
                /** Nom provisoire : à compléter, jamais lu au client. */
                'name_pending' => $customer->name_pending,
                /** Langue préférée (code ISO 639), enregistrée lors d'un appel précédent ou sur la fiche. */
                'preferred_language' => $customer->preferred_language,
                'tickets' => $this->recentTickets($customer->id),
            ],
            'questionnaire' => $version === null ? null : [
                'version_id' => $version->ulid,
                'definition' => $version->definitionData(),
            ],
            'variables' => [
                'client' => ['nom' => $contact->displayName(), 'telephone' => $phone, 'langue' => $language],
                'agent' => ['nom' => $this->agent->name, 'prenom' => explode(' ', trim($this->agent->name))[0]],
                'campagne' => ['nom' => $this->campaign->name, 'periode' => $this->campaign->period_label],
                'commanditaire' => $this->campaign->sponsor,
            ],
        ];
    }

    /**
     * @return list<array{id: string, reference: string, subject: string, status: array{value: string, label: string}, created_at: string}>
     */
    private function recentTickets(int $customerId): array
    {
        $tickets = TicketVisibility::apply(Ticket::query(), $this->agent)
            ->where('customer_id', $customerId)
            ->latest('created_at')
            ->limit(self::RECENT_TICKETS)
            ->get()
            ->all();

        return array_values(array_map(fn (Ticket $ticket): array => [
            'id' => $ticket->ulid,
            'reference' => $ticket->reference,
            'subject' => $ticket->subject,
            'status' => ['value' => $ticket->status->value, 'label' => $ticket->status->label()],
            'created_at' => $ticket->created_at->toIso8601String(),
        ], $tickets));
    }
}
