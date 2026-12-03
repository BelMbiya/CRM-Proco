<?php

namespace App\Http\Requests\Campaigns;

use App\Domain\Reporting\ReportingPeriod;
use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Filtres des statistiques de campagnes : période, campagne, agent, équipe — en liste blanche.
 */
class CampaignStatisticsRequest extends FormRequest
{
    private const ULID = 'regex:/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/';

    public function authorize(): bool
    {
        return Gate::allows('viewAny', Campaign::class);
    }

    public function managesCampaigns(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'campaign' => ['sometimes', 'string', self::ULID],
            'agent' => ['sometimes', 'string', self::ULID],
            'team' => ['sometimes', 'string', self::ULID],
        ];
    }

    /**
     * @return array{campaign: string|null, agent: string|null, team: string|null}
     */
    public function filters(): array
    {
        $value = fn (string $key): ?string => $this->filled($key) ? strtolower($this->string($key)->toString()) : null;

        // 🛡️ Un agent ne voit que ses appels : le filtre « agent » est imposé, jamais choisi.
        $agent = $this->managesCampaigns() ? $value('agent') : (string) $this->user()?->ulid;

        return ['campaign' => $value('campaign'), 'agent' => $agent, 'team' => $value('team')];
    }

    /** Période demandée, en jours de l'entreprise (défaut : aujourd'hui). */
    public function period(string $timezone): ReportingPeriod
    {
        return ReportingPeriod::resolve(
            $this->filled('from') ? $this->string('from')->toString() : null,
            $this->filled('to') ? $this->string('to')->toString() : null,
            $timezone,
            defaultDays: 1,
        );
    }
}
