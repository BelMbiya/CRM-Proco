<?php

namespace App\Http\Requests\Administration;

class UpdateTeamRequest extends TeamRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + ['is_active' => ['sometimes', 'boolean']];
    }

    protected function presence(): string
    {
        return 'sometimes';
    }
}
