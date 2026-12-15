<?php

namespace App\Rules;

use App\Models\Campaign;
use App\Services\Campaigns\AgentBaseManager;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Agent qui peut recevoir une base de cette campagne : actif, droit d'appeler, membre d'une équipe
 * affectée. Les identifiants éligibles sont chargés UNE fois pour toute la liste validée.
 */
final class EligibleCampaignAgent implements ValidationRule
{
    /** @var array<string, int>|null ulid => id */
    private ?array $eligible = null;

    public function __construct(private readonly Campaign $campaign) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->eligible ??= app(AgentBaseManager::class)->eligible($this->campaign)->pluck('users.id', 'users.ulid')->all();

        if (! is_string($value) || ! array_key_exists(strtolower($value), $this->eligible)) {
            $fail('Cet agent ne peut pas recevoir de numéros : il doit être actif, avoir le droit d\'appeler et appartenir à une équipe de la campagne.');
        }
    }
}
