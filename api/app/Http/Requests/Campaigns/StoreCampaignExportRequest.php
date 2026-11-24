<?php

namespace App\Http\Requests\Campaigns;

use App\Domain\Campaign\CallOutcome;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Demander l'export Excel des résultats (mêmes filtres que la liste). Réservé à `campaigns.export`.
 */
class StoreCampaignExportRequest extends FormRequest
{
    private const ULID = 'regex:/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/';

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermissionTo(Permission::CampaignsExport->value);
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
