<?php

namespace App\Services\Campaigns;

use App\Domain\Campaign\ProfileField;
use App\Models\CallAttempt;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;

/**
 * Reporte sur la fiche client ce que le client vient de dire (US-3.9) : le dernier appel l'emporte.
 * Seuls les champs en liste blanche (ProfileField) sont écrits ; rien n'est écrit, ni audité, si la
 * valeur ne change pas. À appeler dans une transaction courte : verrou de la seule ligne client,
 * une modification concurrente de la fiche est sérialisée, jamais perdue.
 */
class CustomerProfileRecorder
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, string>  $values  champ => valeur
     */
    public function record(User $agent, int $customerId, array $values, CallAttempt $attempt): void
    {
        $allowed = array_intersect_key($values, array_flip(array_column(ProfileField::cases(), 'value')));
        if ($allowed === []) {
            return;
        }

        /** @var Customer $customer */
        $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
        $before = [];
        $after = [];

        foreach ($allowed as $field => $value) {
            $customer->setAttribute($field, $value);
            if ($customer->isDirty($field)) {
                $before[$field] = $customer->getOriginal($field);
                $after[$field] = $value;
            }
        }

        if ($after === []) {
            return;
        }

        $customer->save();
        $this->audit->record('customer.language-recorded', target: $customer, changes: ['before' => $before, 'after' => $after], metadata: ['call' => $attempt->ulid], actor: $agent);
    }
}
