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
 * Une question à choix unique peut être LIÉE à un champ de la fiche client (`profile_field`, US-3.9) :
 * chaque choix porte alors la valeur à enregistrer (`profile_value`, null = « n'enregistre rien »).
 *
 * @phpstan-type Option array{key: string, label: string, action: string|null, profile_value: string|null}
 * @phpstan-type Question array{key: string, type: string, label: string, help: string|null, required: bool, options: list<Option>, min: int|float|null, max: int|float|null, visible_if: array{question: string, equals: list<string>}|null, profile_field: string|null}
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
            'questions.*.options.*.profile_value' => ['nullable', 'string', 'max:20'],
            'questions.*.min' => ['nullable', 'numeric'],
            'questions.*.max' => ['nullable', 'numeric'],
            'questions.*.visible_if' => ['nullable', 'array'],
            'questions.*.visible_if.question' => ['required_with:questions.*.visible_if', 'string'],
            'questions.*.visible_if.equals' => ['required_with:questions.*.visible_if', 'array', 'list', 'min:1'],
            'questions.*.visible_if.equals.*' => ['string'],
            'questions.*.profile_field' => ['nullable', 'string', Rule::enum(ProfileField::class)],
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
     * Valeurs à reporter sur la fiche client d'après les réponses d'un appel (US-3.9).
     * Une question sans réponse, ou un choix sans valeur (« Autre »), n'écrit rien.
     *
     * @param  array<string, mixed>  $answers  réponses validées (clé de question => clé de choix)
     * @return array<string, string> champ de la fiche => valeur
     */
    public function profileValues(array $answers): array
    {
        $values = [];

        foreach ($this->questions as $question) {
            $answer = $answers[$question['key']] ?? null;
            if ($question['profile_field'] === null || ! is_string($answer)) {
                continue;
            }
            foreach ($question['options'] as $option) {
                if ($option['key'] === $answer && $option['profile_value'] !== null) {
                    $values[$question['profile_field']] = $option['profile_value'];
                }
            }
        }

        return $values;
    }

    /**
     * Valeurs de liaison citées par les choix, avec leur chemin (contrôle contre un paramètre).
     *
     * @return array<string, array{field: ProfileField, value: string}> chemin => liaison
     */
    public function profileValuePaths(): array
    {
        $paths = [];

        foreach ($this->questions as $index => $question) {
            if ($question['profile_field'] === null) {
                continue;
            }
            foreach ($question['options'] as $optionIndex => $option) {
                if ($option['profile_value'] !== null) {
                    $paths["questions.{$index}.options.{$optionIndex}.profile_value"] = [
                        'field' => ProfileField::from($question['profile_field']),
                        'value' => $option['profile_value'],
                    ];
                }
            }
        }

        return $paths;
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
        /** @var array<string, true> $linked champs de la fiche déjà alimentés par une question */
        $linked = [];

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

            self::checkProfileLink($validator, $path, $type, $question, $options, $linked);

            $seen[$key] ??= ['index' => $index, 'type' => $type, 'options' => $optionKeys];
        }
    }

    /**
     * Liaison à la fiche client : champ en liste blanche, question à choix unique, une seule
     * question par champ, au moins un choix porteur de valeur, valeurs bien formées.
     *
     * @param  array<string, mixed>  $question
     * @param  list<array<string, mixed>>  $options
     * @param  array<string, true>  $linked
     */
    private static function checkProfileLink(ValidatorInstance $validator, string $path, QuestionType $type, array $question, array $options, array &$linked): void
    {
        $field = is_string($question['profile_field'] ?? null) ? ProfileField::from($question['profile_field']) : null;

        if ($field === null) {
            foreach ($options as $optionIndex => $option) {
                if (($option['profile_value'] ?? null) !== null) {
                    $validator->errors()->add("{$path}.options.{$optionIndex}.profile_value", 'Une valeur de fiche suppose une question liée à la fiche client.');
                }
            }

            return;
        }

        if (! $field->acceptsType($type)) {
            $validator->errors()->add("{$path}.profile_field", 'Seule une question à choix unique peut alimenter la fiche client.');

            return;
        }

        if (isset($linked[$field->value])) {
            $validator->errors()->add("{$path}.profile_field", 'Une autre question alimente déjà ce champ de la fiche.');
        }
        $linked[$field->value] = true;

        $carriers = 0;
        foreach ($options as $optionIndex => $option) {
            $value = $option['profile_value'] ?? null;
            if ($value === null) {
                continue;
            }
            $carriers++;
            if (! is_string($value) || preg_match($field->valuePattern(), $value) !== 1) {
                $validator->errors()->add("{$path}.options.{$optionIndex}.profile_value", 'Valeur invalide pour ce champ de la fiche.');
            }
        }

        if ($carriers === 0) {
            $validator->errors()->add("{$path}.options", 'Indiquez la valeur à enregistrer pour au moins un choix.');
        }
    }

    /**
     * @param  array<string, mixed>  $question
     * @return Question
     */
    private static function normalize(array $question): array
    {
        $type = QuestionType::from((string) $question['type']);
        /** @var list<array{key: string, label: string, action?: string|null, profile_value?: string|null}> $options */
        $options = $type->hasOptions() ? ($question['options'] ?? []) : [];
        /** @var array{question: string, equals: list<string>}|null $condition */
        $condition = $question['visible_if'] ?? null;
        $field = is_string($question['profile_field'] ?? null) ? $question['profile_field'] : null;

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
                'profile_value' => $field === null ? null : ($option['profile_value'] ?? null),
            ], $options),
            'min' => $type === QuestionType::Number && is_numeric($question['min'] ?? null) ? $question['min'] + 0 : null,
            'max' => $type === QuestionType::Number && is_numeric($question['max'] ?? null) ? $question['max'] + 0 : null,
            'visible_if' => $condition === null ? null : [
                'question' => $condition['question'],
                'equals' => array_map('strval', $condition['equals']),
            ],
            'profile_field' => $field,
        ];
    }

    private static function text(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
