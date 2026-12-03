<?php

namespace App\Http\Requests\Settings;

use App\Enums\Setting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageSettings') ?? false;
    }

    /**
     * Toute clé non modifiable (inconnue, ou réservée comme le logo) est explicitement refusée.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (Setting::editable() as $setting) {
            $rules[$setting->value] = ['sometimes', $setting->allowsEmpty() ? 'present' : 'required', ...$setting->rules()];

            foreach ($setting->itemRules() as $path => $itemRules) {
                $rules["{$setting->value}.{$path}"] = $itemRules;
            }
        }

        foreach (array_keys($this->all()) as $key) {
            if (! array_key_exists((string) $key, $rules)) {
                $rules[(string) $key] = ['prohibited'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];

        foreach (Setting::editable() as $setting) {
            if ($this->has($setting->value)) {
                $values[$setting->value] = $setting->normalize($this->validated($setting->value));
            }
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['*.prohibited' => 'Ce paramètre n\'existe pas ou ne peut pas être modifié ici.'];
    }
}
