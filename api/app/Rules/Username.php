<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Format d'un username : 3 à 30 caractères, minuscules ASCII, chiffres, « . », « _ », « - »,
 * commençant par une lettre. Identique à la contrainte CHECK `users_username_format` en base.
 * Les noms d'apparence officielle sont réservés (usurpation auprès des agents).
 */
final class Username implements ValidationRule
{
    public const PATTERN = '/^[a-z][a-z0-9._-]{2,29}$/';

    private const RESERVED = [
        'admin', 'administrator', 'administrateur', 'root', 'system', 'systeme', 'support',
        'superadmin', 'super-admin', 'security', 'securite', 'crm', 'api', 'null', 'undefined',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            $fail('L\'identifiant doit contenir 3 à 30 caractères (lettres minuscules, chiffres, « . », « _ », « - ») et commencer par une lettre.');

            return;
        }

        if (in_array($value, self::RESERVED, true)) {
            $fail('Cet identifiant est réservé.');
        }
    }
}
