<?php

namespace App\Domain\Campaign;

/**
 * Champs de la fiche client qu'une question peut alimenter (US-3.9).
 *
 * 🛡️ Liste blanche : un questionnaire ne peut écrire QUE ces champs (jamais le nom, l'e-mail…).
 * Ouvert à l'extension (OCP) : un nouveau champ = un cas ici + sa règle de valeur.
 */
enum ProfileField: string
{
    case PreferredLanguage = 'preferred_language';

    /** Seule une question à choix UNIQUE peut porter une liaison (une réponse = une valeur). */
    public function acceptsType(QuestionType $type): bool
    {
        return $type === QuestionType::SingleChoice;
    }

    /** Forme de la valeur portée par un choix (le contenu exact est vérifié contre le paramètre). */
    public function valuePattern(): string
    {
        return match ($this) {
            self::PreferredLanguage => '/^[a-z]{2,3}$/',
        };
    }
}
