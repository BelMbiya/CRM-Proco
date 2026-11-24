<?php

namespace App\Http\Requests\Campaigns;

use App\Domain\Campaign\OptionAction;
use App\Domain\Campaign\ProfileField;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Domain\Campaign\QuestionType;
use App\Domain\Customer\CustomerLanguages;
use App\Models\Questionnaire;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Enregistrer le brouillon : définition complète + version de verrou lue par le concepteur.
 * Les erreurs de la définition sont rendues avec leur chemin exact (`definition.questions.2.label`)
 * pour que l'interface les place sous le bon champ.
 */
class SaveQuestionnaireDraftRequest extends FormRequest
{
    private ?QuestionnaireDefinition $definition = null;

    public function authorize(): bool
    {
        return Gate::allows('manage', Questionnaire::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Forme du corps, écrite littéralement pour le contrat OpenAPI (types générés côté front).
        // La validation qui fait foi — limites, unicité, références, variables — est celle de
        // QuestionnaireDefinition (voir after()). Un test garantit que les deux listes de champs concordent.
        return [
            'definition' => ['required', 'array'],
            'definition.intro' => ['nullable', 'string'],
            'definition.closing' => ['nullable', 'string'],
            'definition.questions' => ['required', 'array', 'list'],
            'definition.questions.*' => ['required', 'array'],
            'definition.questions.*.key' => ['required', 'string'],
            'definition.questions.*.type' => ['required', 'string', Rule::enum(QuestionType::class)],
            'definition.questions.*.label' => ['required', 'string'],
            'definition.questions.*.help' => ['nullable', 'string'],
            'definition.questions.*.required' => ['sometimes', 'boolean'],
            'definition.questions.*.options' => ['sometimes', 'array', 'list'],
            'definition.questions.*.options.*.key' => ['required', 'string'],
            'definition.questions.*.options.*.label' => ['required', 'string'],
            'definition.questions.*.options.*.action' => ['nullable', 'string', Rule::enum(OptionAction::class)],
            'definition.questions.*.options.*.profile_value' => ['nullable', 'string'],
            'definition.questions.*.min' => ['nullable', 'numeric'],
            'definition.questions.*.max' => ['nullable', 'numeric'],
            'definition.questions.*.visible_if' => ['nullable', 'array'],
            'definition.questions.*.visible_if.question' => ['required_with:definition.questions.*.visible_if', 'string'],
            'definition.questions.*.visible_if.equals' => ['required_with:definition.questions.*.visible_if', 'array', 'list'],
            'definition.questions.*.visible_if.equals.*' => ['string'],
            'definition.questions.*.profile_field' => ['nullable', 'string', Rule::enum(ProfileField::class)],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                /** @var array<mixed> $data */
                $data = $this->input('definition');
                $this->definition = QuestionnaireDefinition::fromArray($data);
                $this->checkProfileValues($validator, $this->definition);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add("definition.{$field}", $message);
                    }
                }
            }
        }];
    }

    /**
     * Les valeurs de liaison doivent exister dans les paramètres de l'entreprise AU MOMENT de
     * l'écriture (une version publiée reste lisible même si une langue est retirée ensuite).
     */
    private function checkProfileValues(Validator $validator, QuestionnaireDefinition $definition): void
    {
        $languages = CustomerLanguages::current();

        foreach ($definition->profileValuePaths() as $path => $link) {
            // match exhaustif : un nouveau champ liable doit déclarer ici sa liste de référence.
            $known = match ($link['field']) {
                ProfileField::PreferredLanguage => $languages->has($link['value']),
            };

            if (! $known) {
                $validator->errors()->add("definition.{$path}", "La langue « {$link['value']} » ne fait pas partie des langues de l'entreprise.");
            }
        }
    }

    public function definition(): QuestionnaireDefinition
    {
        return $this->definition ?? throw new \LogicException('Définition non validée.');
    }

    public function lockVersion(): int
    {
        return $this->integer('lock_version');
    }
}
