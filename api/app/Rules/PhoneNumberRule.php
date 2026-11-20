<?php

namespace App\Rules;

use App\Domain\Shared\Exceptions\InvalidPhoneNumber;
use App\Domain\Shared\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Numéro valide pour le plan de numérotation international, saisie nationale interprétée
 * avec le pays par défaut du CRM (`crm.phone.default_region`).
 */
final class PhoneNumberRule implements ValidationRule
{
    public static function region(): string
    {
        return (string) config('crm.phone.default_region', 'CD');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('validation.phone')->translate();

            return;
        }

        try {
            PhoneNumber::parse($value, self::region());
        } catch (InvalidPhoneNumber) {
            $fail('validation.phone')->translate();
        }
    }
}
