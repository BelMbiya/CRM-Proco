<?php

namespace App\Queries\Campaigns;

use App\Domain\Reporting\ReportingPeriod;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Appels d'une campagne selon les filtres de résultats — UNE définition partagée par la liste,
 * le rapport et l'export Excel (les chiffres concordent toujours entre les trois).
 *
 * Filtres : période (jours locaux de l'entreprise), agent (ULID), issue.
 */
final class CampaignCallsQuery
{
    /**
     * @param  array{from?: string|null, to?: string|null, agent?: string|null, outcome?: string|null}  $filters
     */
    public function __construct(
        private readonly Campaign $campaign,
        private readonly array $filters,
        private readonly string $timezone,
    ) {}

    /**
     * @return Builder<CallAttempt>
     */
    public function build(): Builder
    {
        $query = CallAttempt::query()->where('call_attempts.campaign_id', $this->campaign->id);

        $period = $this->period();
        if ($period !== null) {
            $query->where('call_attempts.ended_at', '>=', $period->start())->where('call_attempts.ended_at', '<', $period->end());
        }

        $agent = $this->filters['agent'] ?? null;
        if (is_string($agent) && $agent !== '') {
            $query->whereIn('call_attempts.agent_id', User::query()->select('id')->where('ulid', strtolower($agent)));
        }

        $outcome = $this->filters['outcome'] ?? null;
        if (is_string($outcome) && $outcome !== '') {
            $query->where('call_attempts.outcome', $outcome);
        }

        return $query;
    }

    public function period(): ?ReportingPeriod
    {
        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;

        return $from === null && $to === null ? null : ReportingPeriod::resolve($from, $to, $this->timezone, defaultDays: 1);
    }
}
