<?php

namespace App\Http\Requests\Campaigns;

use App\Domain\Campaign\CallOutcome;
use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Filtres des résultats (liste des appels, rapport) : période, agent, issue — en liste blanche.
 */
class CampaignResultsRequest extends FormRequest
{
    private const ULID = 'regex:/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/';

    public function authorize(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'agent' => ['sometimes', 'nullable', 'string', self::ULID],
            'outcome' => ['sometimes', 'nullable', 'string', Rule::enum(CallOutcome::class)],
            'cursor' => ['sometimes', 'string', 'max:500'],
        ];
    }

    /**
     * @return array{from: string|null, to: string|null, agent: string|null, outcome: string|null}
     */
    public function filters(): array
    {
        $value = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;

        return ['from' => $value('from'), 'to' => $value('to'), 'agent' => $value('agent'), 'outcome' => $value('outcome')];
    }
}
