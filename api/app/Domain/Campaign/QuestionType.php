<?php

namespace App\Domain\Campaign;

/**
 * Types de question d'un questionnaire d'appel (US-3.2).
 * « Oui / Non » est un choix unique pré-rempli par le concepteur (ses options portent des actions).
 */
enum QuestionType: string
{
    case SingleChoice = 'single_choice';
    case MultipleChoice = 'multiple_choice';
    case ShortText = 'short_text';
    case LongText = 'long_text';
    case Number = 'number';
    case Date = 'date';
    case Nps = 'nps';

    public function hasOptions(): bool
    {
        return in_array($this, [self::SingleChoice, self::MultipleChoice], true);
    }

    /** Une condition « afficher si » ne peut porter que sur une question à choix. */
    public function canDriveConditions(): bool
    {
        return $this->hasOptions();
    }
}
