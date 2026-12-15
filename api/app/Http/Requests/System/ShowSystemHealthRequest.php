<?php

namespace App\Http\Requests\System;

use App\Enums\Permission;
use App\Services\System\Metrics\MetricsSeries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowSystemHealthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::SystemMonitor->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Plage des courbes : liste blanche.
            'range' => ['sometimes', 'string', Rule::in(array_keys(MetricsSeries::RANGES))],
        ];
    }

    public function range(): string
    {
        return (string) ($this->validated('range') ?? '24h');
    }
}
