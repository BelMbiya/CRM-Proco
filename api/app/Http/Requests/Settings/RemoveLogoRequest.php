<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Retirer un logo : celui du thème clair (par défaut) ou du thème sombre.
 */
class RemoveLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageSettings');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['variant' => ['sometimes', 'string', 'in:light,dark']];
    }

    public function isDark(): bool
    {
        return $this->query('variant') === 'dark';
    }
}
