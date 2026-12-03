<?php

namespace App\Services\Campaigns;

use App\Domain\Shared\PhoneNumber;
use App\Models\CallAttempt;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Un numéro appelé rejoint les clients (US-3.12).
 *
 * - numéro sans fiche : fiche créée (nom du contact, sinon nom provisoire à compléter) ;
 * - fiche provisoire et vrai nom donné depuis : le nom est complété ;
 * - fiche existante : simplement liée au contact, son identité fait foi.
 *
 * Idempotent. Unicité du numéro garantie par l'index unique : si une fiche est créée à la main au
 * même instant, la transaction perdante est annulée puis rejouée sur la fiche gagnante.
 */
class CalledCustomerRegistrar
{
    public function __construct(
        private readonly CustomerProfileRecorder $profile,
        private readonly AuditLogger $audit,
    ) {}

    public function register(CallAttempt $attempt): void
    {
        try {
            $this->write($attempt);
        } catch (UniqueConstraintViolationException) {
            $this->write($attempt);
        }
    }

    private function write(CallAttempt $attempt): void
    {
        DB::transaction(function () use ($attempt): void {
            /** @var CampaignContact $contact */
            $contact = CampaignContact::query()->whereKey($attempt->campaign_contact_id)->lockForUpdate()->firstOrFail();
            /** @var User $agent */
            $agent = User::query()->findOrFail($attempt->agent_id);

            $customer = $this->existing($contact);
            if ($customer === null) {
                $customer = $this->create($contact, $attempt, $agent);
            } else {
                $this->complete($customer, $contact, $attempt, $agent);
            }

            if ($contact->customer_id !== null) {
                return; // Fiche déjà reconnue pendant l'appel : le profil a été enregistré à ce moment-là.
            }

            $contact->customer_id = $customer->id;
            $contact->name = $contact->displayName();
            $contact->save();
            $this->recordProfile($customer, $attempt, $agent);
        });
    }

    private function existing(CampaignContact $contact): ?Customer
    {
        $id = $contact->customer_id
            ?? CustomerPhone::query()->where('phone', $contact->phone)->value('customer_id');

        return $id === null ? null : Customer::query()->whereKey($id)->lockForUpdate()->first();
    }

    private function create(CampaignContact $contact, CallAttempt $attempt, User $agent): Customer
    {
        $customer = new Customer(['name' => $contact->name ?? 'Client '.PhoneNumber::fromE164($contact->phone)->international()]);
        $customer->name_pending = $contact->name === null;
        $customer->created_by = $agent->id;
        $customer->save();

        CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => $contact->phone, 'is_primary' => true]);

        $this->audit->record('customer.created', target: $customer, metadata: ['source' => 'campaign-call', 'call' => $attempt->ulid], actor: $agent);

        return $customer;
    }

    private function complete(Customer $customer, CampaignContact $contact, CallAttempt $attempt, User $agent): void
    {
        if (! $customer->name_pending || $contact->name === null) {
            return;
        }

        $before = $customer->name;
        $customer->name = $contact->name;
        $customer->name_pending = false;
        $customer->save();

        $this->audit->record('customer.updated', target: $customer,
            changes: ['before' => ['name' => $before], 'after' => ['name' => $customer->name]],
            metadata: ['source' => 'campaign-call', 'call' => $attempt->ulid], actor: $agent);
    }

    /** Langue répondue pendant l'appel, sauf si un appel plus récent a eu lieu (il fait foi). */
    private function recordProfile(Customer $customer, CallAttempt $attempt, User $agent): void
    {
        $superseded = CallAttempt::query()
            ->where('campaign_contact_id', $attempt->campaign_contact_id)
            ->where('id', '>', $attempt->id)
            ->exists();

        if (! $superseded && $attempt->outcome->recordsAnswers()) {
            $values = $attempt->questionnaireVersion->toDefinition()->profileValues($attempt->answerMap());
            $this->profile->record($agent, $customer->id, $values, $attempt);
        }
    }
}
