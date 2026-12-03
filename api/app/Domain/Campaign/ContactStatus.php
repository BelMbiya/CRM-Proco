<?php

namespace App\Domain\Campaign;

/**
 * Statut d'un contact de la liste d'appels (US-3.4 / US-3.5).
 *
 * À appeler → en cours (réservé par un agent) → abouti | refus | rappel | relance | épuisé |
 * faux numéro | hors cible. Les statuts « pending » et « callback » alimentent la file.
 */
enum ContactStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Callback = 'callback';
    case Completed = 'completed';
    case Refused = 'refused';
    case Invalid = 'invalid';
    case OutOfTarget = 'out_of_target';
    case Exhausted = 'exhausted';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À appeler',
            self::InProgress => 'En cours d\'appel',
            self::Callback => 'Rappel prévu',
            self::Completed => 'Entretien abouti',
            self::Refused => 'Refus',
            self::Invalid => 'Faux numéro',
            self::OutOfTarget => 'Hors cible',
            self::Exhausted => 'Injoignable',
        };
    }

    /** Le contact ne sera plus appelé. */
    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Refused, self::Invalid, self::OutOfTarget, self::Exhausted], true);
    }
}
