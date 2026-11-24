<?php

namespace App\Domain\Campaign;

/**
 * Issue d'un appel, choisie par l'agent en fin d'appel. Chaque tentative est tracée — y compris
 * « pas de réponse », « occupé », « messagerie », invisibles dans l'ancien fichier Excel.
 */
enum CallOutcome: string
{
    case Completed = 'completed';
    case Refused = 'refused';
    case Callback = 'callback';
    case NoAnswer = 'no_answer';
    case Busy = 'busy';
    case Voicemail = 'voicemail';
    case WrongNumber = 'wrong_number';
    case OutOfTarget = 'out_of_target';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Entretien abouti',
            self::Refused => 'Refus',
            self::Callback => 'Rappel demandé',
            self::NoAnswer => 'Pas de réponse',
            self::Busy => 'Occupé',
            self::Voicemail => 'Messagerie',
            self::WrongNumber => 'Faux numéro',
            self::OutOfTarget => 'Hors cible',
        };
    }

    /** Le client n'a pas été joint : on retentera selon les règles de la campagne. */
    public function isUnreached(): bool
    {
        return in_array($this, [self::NoAnswer, self::Busy, self::Voicemail], true);
    }

    /** Le client a été joint et a répondu à tout ou partie du questionnaire. */
    public function recordsAnswers(): bool
    {
        return in_array($this, [self::Completed, self::Refused, self::Callback, self::OutOfTarget], true);
    }
}
