<?php

namespace App\Domain\Campaign;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Validation des réponses d'un appel contre la version FIGÉE du questionnaire (US-3.5).
 *
 * - Seules les questions connues et VISIBLES (conditions « afficher si » appliquées) sont gardées.
 * - Chaque valeur est contrôlée selon son type (choix existants, bornes, date réelle, note 0-10).
 * - Les questions obligatoires visibles ne sont exigées que pour un entretien abouti : un refus ou
 *   un rappel garde les réponses déjà données.
 */
final class AnswerValidator
{
    public const MAX_TEXT = 2000;

    /**
     * @param  array<mixed>  $answers
     * @return array<string, string|int|float|list<string>> réponses normalisées
     *
     * @throws ValidationException
     */
    public static function validate(QuestionnaireDefinition $definition, array $answers, bool $complete): array
    {
        $errors = [];
        $clean = [];
        $known = array_column($definition->questions, 'key');

        foreach (array_keys($answers) as $key) {
            if (! in_array($key, $known, true)) {
                $errors["answers.{$key}"] = ['Question inconnue.'];
            }
        }

        foreach ($definition->questions as $question) {
            if (! self::isVisible($question, $clean)) {
                continue;
            }

            $key = $question['key'];
            $raw = $answers[$key] ?? null;

            if ($raw === null || $raw === '' || $raw === []) {
                if ($complete && $question['required']) {
                    $errors["answers.{$key}"] = ['Réponse obligatoire.'];
                }

                continue;
            }

            $value = self::normalize($question, $raw);
            if ($value === null) {
                $errors["answers.{$key}"] = ['Réponse invalide pour cette question.'];

                continue;
            }

            $clean[$key] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * Question posée compte tenu des réponses données (condition « afficher si »).
     *
     * @param  array{visible_if: array{question: string, equals: list<string>}|null}  $question
     * @param  array<string, mixed>  $given
     */
    public static function isVisible(array $question, array $given): bool
    {
        $condition = $question['visible_if'];
        if ($condition === null) {
            return true;
        }

        $answer = $given[$condition['question']] ?? null;
        $chosen = is_array($answer) ? $answer : (is_string($answer) ? [$answer] : []);

        return array_intersect($chosen, $condition['equals']) !== [];
    }

    /**
     * @param  array{type: string, options: list<array{key: string}>, min: int|float|null, max: int|float|null}  $question
     * @return string|int|float|list<string>|null null = invalide
     */
    private static function normalize(array $question, mixed $raw): string|int|float|array|null
    {
        $options = array_column($question['options'], 'key');

        return match (QuestionType::from($question['type'])) {
            QuestionType::SingleChoice => is_string($raw) && in_array($raw, $options, true) ? $raw : null,
            QuestionType::MultipleChoice => is_array($raw) && Arr::isList($raw) && $raw !== []
                && array_diff($raw, $options) === [] && count(array_unique($raw)) === count($raw)
                ? array_map('strval', $raw) : null,
            QuestionType::ShortText, QuestionType::LongText => self::text($raw, $question['type'] === 'short_text' ? 255 : self::MAX_TEXT),
            QuestionType::Number => self::number($raw, $question['min'], $question['max']),
            QuestionType::Date => is_string($raw) && self::isDate($raw) ? $raw : null,
            QuestionType::Nps => is_numeric($raw) && (int) $raw == $raw && (int) $raw >= 0 && (int) $raw <= 10 ? (int) $raw : null,
        };
    }

    private static function text(mixed $raw, int $max): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $text = trim($raw);

        return $text === '' || mb_strlen($text) > $max ? null : $text;
    }

    private static function number(mixed $raw, int|float|null $min, int|float|null $max): int|float|null
    {
        if (! is_numeric($raw)) {
            return null;
        }
        $value = $raw + 0;
        if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
            return null;
        }

        return $value;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
