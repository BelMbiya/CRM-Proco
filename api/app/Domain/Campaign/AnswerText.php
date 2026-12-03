<?php

namespace App\Domain\Campaign;

/**
 * Réponse en clair : libellés des choix (et non leurs clés), nombres et textes tels quels.
 * Partagé par l'export des résultats et le PV Excel.
 */
final class AnswerText
{
    /**
     * @param  array{options: list<array{key: string, label: string}>}  $question
     */
    public static function of(array $question, mixed $value): string
    {
        $labels = array_column($question['options'], 'label', 'key');

        return match (true) {
            $value === null => '',
            is_array($value) => implode(' ; ', array_map(fn ($key) => $labels[$key] ?? (string) $key, $value)),
            is_string($value) && isset($labels[$value]) => $labels[$value],
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
