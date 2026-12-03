<?php

namespace App\Http\Requests\Campaigns;

/**
 * Créer un questionnaire (un brouillon v1 est préparé automatiquement).
 */
class StoreQuestionnaireRequest extends QuestionnaireRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120', $this->uniqueName()],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
