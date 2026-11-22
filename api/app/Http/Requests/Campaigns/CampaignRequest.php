<?php

namespace App\Http\Requests\Campaigns;

use App\Models\Campaign;
use App\Models\QuestionnaireVersion;
use App\Models\Team;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/**
 * Socle commun à la création (StoreCampaignRequest) et à la modification (UpdateCampaignRequest) :
 * contrôles croisés et normalisation. Les règles sont déclarées dans chaque sous-classe, sans
 * condition, pour que le contrat OpenAPI soit exact.
 * Le statut ne s'écrit jamais ici : uniquement par une transition (mass assignment refusé).
 */
abstract class CampaignRequest extends FormRequest
{
    protected const ULID = 'regex:/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/';

    protected const TIME = 'date_format:H:i';

    public function authorize(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    protected function activeTeam(): Exists
    {
        return Rule::exists(Team::class, 'ulid')->where('is_active', true);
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

            $campaign = $this->campaign();
            $startsOn = $this->has('starts_on') ? $this->input('starts_on') : $campaign?->starts_on?->format('Y-m-d');
            $endsOn = $this->has('ends_on') ? $this->input('ends_on') : $campaign?->ends_on?->format('Y-m-d');
            if (is_string($startsOn) && is_string($endsOn) && $endsOn < $startsOn) {
                $validator->errors()->add('ends_on', 'La fin de la campagne doit suivre son début.');
            }

            /** @var array{start?: string, end?: string} $window */
            $window = $this->input('call_window', []);
            if (isset($window['start'], $window['end']) && $window['end'] <= $window['start']) {
                $validator->errors()->add('call_window.end', 'La fin de la plage d\'appel doit suivre son début.');
            }

            // Les réponses sont liées à la version posée : le questionnaire est figé dès le lancement.
            if ($campaign !== null && $this->has('questionnaire_version_id') && ! $campaign->status->allowsQuestionnaireChange()) {
                $validator->errors()->add('questionnaire_version_id', 'Le questionnaire ne peut plus être changé : la campagne a été lancée.');
            }
        }];
    }

    /**
     * Valeurs normalisées pour le modèle (les équipes sont renvoyées à part).
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];
        foreach (['name', 'sponsor', 'period_label', 'description', 'starts_on', 'ends_on', 'max_attempts', 'retry_delay_minutes'] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $values[$field] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
            }
        }
        if ($this->has('questionnaire_version_id')) {
            $values['questionnaire_version_id'] = $this->filled('questionnaire_version_id')
                ? QuestionnaireVersion::query()->where('ulid', strtolower($this->string('questionnaire_version_id')->toString()))->value('id')
                : null;
        }
        if ($this->has('call_window')) {
            $values['call_window_start'] = $this->input('call_window.start');
            $values['call_window_end'] = $this->input('call_window.end');
        }

        return $values;
    }

    /**
     * @return list<string>|null null = équipes inchangées
     */
    public function teamIds(): ?array
    {
        if (! $this->has('team_ids')) {
            return null;
        }

        /** @var list<string> $ids */
        $ids = array_map(fn ($id) => strtolower((string) $id), (array) $this->input('team_ids'));

        return $ids;
    }

    public function campaign(): ?Campaign
    {
        $campaign = $this->route('campaign');

        return $campaign instanceof Campaign ? $campaign : null;
    }

    protected function publishedVersion(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $published = is_string($value) && QuestionnaireVersion::query()
                ->where('ulid', strtolower($value))
                ->where('status', QuestionnaireVersion::PUBLISHED)
                ->exists();

            if (! $published) {
                $fail('Choisissez une version PUBLIÉE d\'un questionnaire.');
            }
        };
    }

    protected function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = is_string($value) && Campaign::query()
                ->whereRaw('lower(name) = lower(?)', [trim($value)])
                ->when($this->campaign(), fn ($query, Campaign $current) => $query->whereKeyNot($current->getKey()))
                ->exists();

            if ($taken) {
                $fail('Une campagne porte déjà ce nom.');
            }
        };
    }
}
