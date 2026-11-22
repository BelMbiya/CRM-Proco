<?php

namespace App\Domain\Campaign;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Définition d'un questionnaire d'appel (US-3.2) : objet valeur immuable, validé côté serveur
 * quel que soit le contenu envoyé par l'interface, stocké en jsonb dans une VERSION.
 *
 * Règles : clés stables (elles deviennent des colonnes d'export), 50 questions et 20 options au
 * plus, conditions « afficher si » uniquement sur une question à choix PRÉCÉDENTE, actions et
 * variables de script en liste blanche.
 *
 * @phpstan-type Option array{key: string, label: string, action: string|null}
 * @phpstan-type Question array{key: string, type: string, label: string, help: string|null, required: bool, options: list<Option>, min: int|float|null, max: int|float|null, visible_if: array{question: string, equals: list<string>}|null}
 */
final class QuestionnaireDefinition
{
    public const MAX_QUESTIONS = 50;

    public const MAX_OPTIONS = 20;

    private const KEY = 'regex:/^[a-z][a-z0-9_]{0,39}$/';

    /**
     * @param  list<Question>  $questions
     */
    private function __construct(
        public readonly ?string $intro,
        public readonly ?string $closing,
        public readonly array $questions,
    ) {}

    /**
     * @param  array<mixed>  $data
     *
     * @throws ValidationException
     */
    public static function fromArray(array $data): self
    {
        $validator = Validator::make($data, self::rules());

        $validator->after(fn (ValidatorInstance $v) => self::crossChecks($v, $data));
        $validator->validate();

        /** @var list<array<string, mixed>> $questions */
        $questions = $data['questions'];

        return new self(
            self::text($data['intro'] ?? null),
            self::text($data['closing'] ?? null),
            array_map(self::normalize(...), $questions),
        );
    }

    /**
     * Règles structurelles (champ par champ). Les contrôles croisés (unicité, références,
     * variables) sont dans `crossChecks`.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'intro' => ['nullable', 'string', 'max:3000'],
            'closing' => ['nullable', 'string', 'max:1000'],
            'questions' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_QUESTIONS],
            'questions.*' => ['required', 'array'],
            'questions.*.key' => ['required', 'string', self::KEY],
            'questions.*.type' => ['required', 'string', Rule::enum(QuestionType::class)],
            'questions.*.label' => ['required', 'string', 'max:500'],
            'questions.*.help' => ['nullable', 'string', 'max:1000'],
            'questions.*.required' => ['sometimes', 'boolean'],
            'questions.*.options' => ['sometimes', 'array', 'list', 'max:'.self::MAX_OPTIONS],
            'questions.*.options.*.key' => ['required', 'string', self::KEY],
            'questions.*.options.*.label' => ['required', 'string', 'max:200'],
            'questions.*.options.*.action' => ['nullable', 'string', Rule::enum(OptionAction::class)],
            'questions.*.min' => ['nullable', 'numeric'],
            'questions.*.max' => ['nullable', 'numeric'],
            'questions.*.visible_if' => ['nullable', 'array'],
            'questions.*.visible_if.question' => ['required_with:questions.*.visible_if', 'string'],
            'questions.*.visible_if.equals' => ['required_with:questions.*.visible_if', 'array', 'list', 'min:1'],
            'questions.*.visible_if.equals.*' => ['string'],
        ];
    }

    /**
     * @return array{intro: string|null, closing: string|null, questions: list<Question>}
     */
    public function toArray(): array
    {
        return ['intro' => $this->intro, 'closing' => $this->closing, 'questions' => $this->questions];
    }

    public function actionFor(string $questionKey, string $optionKey): ?OptionAction
    {
        foreach ($this->questions as $question) {
            if ($question['key'] !== $questionKey) {
                continue;
            }
            foreach ($question['options'] as $option) {
                if ($option['key'] === $optionKey) {
                    return $option['action'] === null ? null : OptionAction::from($option['action']);
                }
            }
        }

        return null;
    }

    /**
     * Contrôles qui dépassent une règle par champ : unicité, références, variables, bornes.
     *
     * @param  array<mixed>  $data
     */
    private static function crossChecks(ValidatorInstance $validator, array $data): void
    {
        if ($validator->errors()->isNotEmpty() || ! is_array($data['questions'] ?? null)) {
            return;
        }

        foreach (['intro', 'closing'] as $field) {
            if (is_string($data[$field] ?? null) && ($unknown = ScriptVariables::unknownIn($data[$field])) !== []) {
                $validator->errors()->add($field, 'Variable inconnue : {'.implode('}, {', $unknown).'}.');
            }
        }

        /** @var array<string, array{index: int, type: QuestionType, options: list<string>}> $seen */
        $seen = [];

        foreach ($data['questions'] as $index => $question) {
            /** @var array<string, mixed> $question */
            $path = "questions.{$index}";
            $key = (string) $question['key'];
            $type = QuestionType::from((string) $question['type']);
            /** @var list<array{key: string}> $options */
            $options = $question['options'] ?? [];

            if (isset($seen[$key])) {
                $validator->errors()->add("{$path}.key", "La clé « {$key} » est déjà utilisée par une autre question.");
            }

            foreach (['label', 'help'] as $field) {
                if (is_string($question[$field] ?? null) && ($unknown = ScriptVariables::unknownIn($question[$field])) !== []) {
                    $validator->errors()->add("{$path}.{$field}", 'Variable inconnue : {'.implode('}, {', $unknown).'}.');
                }
            }

            if ($type->hasOptions() && $options === []) {
                $validator->errors()->add("{$path}.options", 'Ajoutez au moins un choix.');
            }

            $optionKeys = [];
            foreach ($options as $optionIndex => $option) {
                if (in_array($option['key'], $optionKeys, true)) {
                    $validator->errors()->add("{$path}.options.{$optionIndex}.key", 'Deux choix ont la même clé.');
                }
                $optionKeys[] = $option['key'];
            }

            if ($type === QuestionType::Number && isset($question['min'], $question['max']) && $question['min'] > $question['max']) {
                $validator->errors()->add("{$path}.max", 'Le maximum doit être supérieur ou égal au minimum.');
            }

            if (is_array($question['visible_if'] ?? null)) {
                /** @var array{question: string, equals: list<string>} $condition */
                $condition = $question['visible_if'];
                $source = $seen[$condition['question']] ?? null;

                if ($source === null || ! $source['type']->canDriveConditions()) {
                    $validator->errors()->add("{$path}.visible_if.question", 'La condition doit porter sur une question à choix placée avant celle-ci.');
                } elseif (array_diff($condition['equals'], $source['options']) !== []) {
                    $validator->errors()->add("{$path}.visible_if.equals", 'La condition cite un choix qui n\'existe pas.');
                }
            }

            $seen[$key] ??= ['index' => $index, 'type' => $type, 'options' => $optionKeys];
        }
    }

    /**
     * @param  array<string, mixed>  $question
     * @return Question
     */
    private static function normalize(array $question): array
    {
        $type = QuestionType::from((string) $question['type']);
        /** @var list<array{key: string, label: string, action?: string|null}> $options */
        $options = $type->hasOptions() ? ($question['options'] ?? []) : [];
        /** @var array{question: string, equals: list<string>}|null $condition */
        $condition = $question['visible_if'] ?? null;

        return [
            'key' => (string) $question['key'],
            'type' => $type->value,
            'label' => trim((string) $question['label']),
            'help' => self::text($question['help'] ?? null),
            'required' => (bool) ($question['required'] ?? false),
            'options' => array_map(fn (array $option): array => [
                'key' => $option['key'],
                'label' => trim($option['label']),
                'action' => $option['action'] ?? null,
            ], $options),
            'min' => $type === QuestionType::Number && is_numeric($question['min'] ?? null) ? $question['min'] + 0 : null,
            'max' => $type === QuestionType::Number && is_numeric($question['max'] ?? null) ? $question['max'] + 0 : null,
            'visible_if' => $condition === null ? null : [
                'question' => $condition['question'],
                'equals' => array_map('strval', $condition['equals']),
            ],
        ];
    }

    private static function text(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
