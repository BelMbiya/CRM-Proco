<?php

namespace App\Rules;

use App\Domain\Sla\BusinessCalendar;
use App\Domain\Ticket\TicketPriority;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/**
 * Règles des paramètres SLA (horaires ouvrés, jours fériés, délais cibles).
 * Fabrique de règles : une méthode par paramètre, chacune autonome et testée par les tests de paramètres.
 */
final class SlaSettingRules
{
    public static function businessHours(): ValidationRule
    {
        return new class implements ValidationRule
        {
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if (! is_array($value) || array_diff(array_map('strval', array_keys($value)), ['1', '2', '3', '4', '5', '6', '7']) !== []) {
                    $fail('Horaires invalides : un jour de 1 (lundi) à 7 (dimanche) par clé.');

                    return;
                }

                foreach ($value as $ranges) {
                    if (! is_array($ranges) || count($ranges) > 4 || ! array_is_list($ranges)) {
                        $fail('Quatre plages horaires au plus par jour.');

                        return;
                    }

                    $previousEnd = -1;
                    foreach ($ranges as $range) {
                        if (! is_array($range) || count($range) !== 2 || ! is_string($range[0] ?? null) || ! is_string($range[1] ?? null)) {
                            $fail('Chaque plage est une paire [début, fin] au format HH:MM.');

                            return;
                        }
                        $start = (int) str_replace(':', '', $range[0]);
                        if ($start <= $previousEnd) {
                            $fail('Les plages d\'une même journée ne doivent pas se chevaucher.');

                            return;
                        }
                        $previousEnd = (int) str_replace(':', '', $range[1]);
                    }
                }

                try {
                    /** @var array<int|string, list<array{0: string, 1: string}>> $value */
                    BusinessCalendar::fromConfig($value, [], 'UTC');
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }
        };
    }

    public static function holidays(): ValidationRule
    {
        return new class implements ValidationRule
        {
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if (! is_array($value) || ! array_is_list($value) || count($value) > 100) {
                    $fail('Liste de jours fériés invalide (100 au plus).');

                    return;
                }

                foreach ($value as $day) {
                    $valid = is_string($day) && (
                        (preg_match('/^(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int) $m[1], (int) $m[2], 2024))
                        || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
                    );

                    if (! $valid) {
                        $fail('Jour férié invalide : « MM-JJ » (chaque année) ou « AAAA-MM-JJ » (une seule fois).');

                        return;
                    }
                }
            }
        };
    }

    public static function targets(): ValidationRule
    {
        return new class implements ValidationRule
        {
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $priorities = array_map(fn (TicketPriority $p) => $p->value, TicketPriority::cases());

                if (! is_array($value) || array_diff($priorities, array_keys($value)) !== [] || array_diff(array_keys($value), $priorities) !== []) {
                    $fail('Un délai cible par priorité est requis (basse, normale, haute, critique).');

                    return;
                }

                foreach ($value as $target) {
                    $first = $target['first_response'] ?? null;
                    $resolution = $target['resolution'] ?? null;

                    if (! is_int($first) || ! is_int($resolution) || $first < 5 || $resolution > 60 * 24 * 30 || $resolution < $first) {
                        $fail('Délais en minutes ouvrées : première réponse ≥ 5, résolution ≥ première réponse et ≤ 30 jours.');

                        return;
                    }
                }
            }
        };
    }
}
