<?php

namespace App\Http\Requests\Settings;

use App\Enums\LogoVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Retirer un logo : celui du thème clair (par défaut), du thème sombre, ou l'icône de l'onglet.
 */
class RemoveLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageSettings');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['variant' => ['sometimes', 'string', Rule::enum(LogoVariant::class)]];
    }

    public function variant(): LogoVariant
    {
        return $this->enum('variant', LogoVariant::class) ?? LogoVariant::Light;
    }
}
