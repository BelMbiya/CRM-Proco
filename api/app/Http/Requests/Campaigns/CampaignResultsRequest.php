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

    /** Tailles de page proposées (liste blanche). */
    private const PAGE_SIZES = [10, 20, 50];

    /**
     * Pilotage, ou agent qui passe les appels de la campagne (il ne verra alors que les siens :
     * voir `filters()`). Hors périmètre : la politique répond 404.
     */
    public function authorize(): bool
    {
        $campaign = $this->route('campaign');

        if ($this->managesCampaigns()) {
            return true;
        }
        if (! $campaign instanceof Campaign) {
            return false;
        }

        // Réponse de la politique telle quelle : 404 hors périmètre (pas d'énumération), 403 sinon.
        Gate::authorize('call', $campaign);

        return true;
    }

    public function managesCampaigns(): bool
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
            'per_page' => ['sometimes', 'integer', Rule::in(self::PAGE_SIZES)],
            'cursor' => ['sometimes', 'string', 'max:500'],
        ];
    }

    public function perPage(): int
    {
        return $this->integer('per_page', 50);
    }

    /**
     * @return array{from: string|null, to: string|null, agent: string|null, outcome: string|null}
     */
    public function filters(): array
    {
        $value = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;

        // 🛡️ Un agent ne voit que ses appels : le filtre « agent » est imposé, jamais choisi.
        $agent = $this->managesCampaigns() ? $value('agent') : $this->user()?->ulid;

        return ['from' => $value('from'), 'to' => $value('to'), 'agent' => $agent, 'outcome' => $value('outcome')];
    }
}
