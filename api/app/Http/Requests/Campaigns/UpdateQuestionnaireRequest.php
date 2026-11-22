<?php

namespace App\Http\Requests\Campaigns;

/**
 * Renommer, décrire, archiver ou désarchiver un questionnaire (champs envoyés seulement).
 */
class UpdateQuestionnaireRequest extends QuestionnaireRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:120', $this->uniqueName()],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'archived' => ['sometimes', 'boolean'],
        ];
    }
}
