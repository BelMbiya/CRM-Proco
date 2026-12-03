<?php

namespace App\Http\Requests\Campaigns;

use App\Models\Questionnaire;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Socle de StoreQuestionnaireRequest / UpdateQuestionnaireRequest (règles sans condition dans
 * chaque sous-classe : contrat OpenAPI exact).
 */
abstract class QuestionnaireRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', Questionnaire::class);
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * @return array{name?: string, description?: string|null, archived?: bool}
     */
    public function changes(): array
    {
        $changes = [];
        if ($this->has('name')) {
            $changes['name'] = $this->string('name')->toString();
        }
        if ($this->has('description')) {
            $changes['description'] = $this->filled('description') ? $this->string('description')->toString() : null;
        }
        if ($this->has('archived')) {
            $changes['archived'] = $this->boolean('archived');
        }

        return $changes;
    }

    public function questionnaire(): ?Questionnaire
    {
        $questionnaire = $this->route('questionnaire');

        return $questionnaire instanceof Questionnaire ? $questionnaire : null;
    }

    protected function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = is_string($value) && Questionnaire::query()
                ->whereRaw('lower(name) = lower(?)', [trim($value)])
                ->when($this->questionnaire(), fn ($query, Questionnaire $current) => $query->whereKeyNot($current->getKey()))
                ->exists();

            if ($taken) {
                $fail('Un questionnaire porte déjà ce nom.');
            }
        };
    }
}
