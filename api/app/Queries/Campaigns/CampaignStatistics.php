<?php

namespace App\Queries\Campaigns;

use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\ContactStatus;
use App\Domain\Reporting\ReportingPeriod;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques des campagnes d'appels (US-3.10) : vue d'ensemble, par campagne, par agent.
 *
 * Une seule agrégation (campagne × agent × issue) alimente totaux, lignes et issues : les chiffres
 * concordent par construction, et le nombre de requêtes ne dépend pas du volume.
 *
 * Définitions : joints = le client a répondu (abouti, refus, rappel, hors cible) ; non joints =
 * pas de réponse, occupé, messagerie ; un faux numéro n'est ni l'un ni l'autre. Durée = temps passé
 * sur la fiche d'appel (l'appel lui-même a lieu hors du CRM).
 *
 * @phpstan-type Counts array{calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int}
 * @phpstan-type CampaignRow array{id: string, name: string, status: array{value: string, label: string}, calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int, agents: int, contacts: array{total: int, done: int}|null}
 * @phpstan-type AgentRow array{id: string, name: string, team: array{id: string, name: string}|null, calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int, campaigns: int}
 * @phpstan-type Stats array{totals: array{calls: int, reached: int, completed: int, refused: int, callbacks: int, unreached: int, talk_seconds: int, average_duration_seconds: int, agents: int, campaigns: int}, outcomes: array<string, int>, daily: list<array{date: string, calls: int, completed: int}>, campaigns: list<CampaignRow>, agents: list<AgentRow>}
 * @phpstan-type Group object{campaign_id: int|string, agent_id: int|string, outcome: string, calls: int|string, seconds: int|string}
 */
final class CampaignStatistics
{
    /**
     * @param  array{campaign: string|null, agent: string|null, team: string|null}  $filters
     * @param  bool  $steering  pilotage : campagnes ouvertes sans appel et avancement des listes
     */
    public function __construct(
        private readonly ReportingPeriod $period,
        private readonly array $filters,
        private readonly bool $steering,
    ) {}

    /**
     * @return Stats
     */
    public function run(): array
    {
        $groups = $this->groups();

        /** @var array<string, int> $outcomes */
        $outcomes = [];
        foreach (CallOutcome::cases() as $outcome) {
            $outcomes[$outcome->value] = $this->sum($groups->where('outcome', $outcome->value), 'calls');
        }

        return [
            'totals' => [
                ...$this->counts($groups),
                'agents' => $groups->unique('agent_id')->count(),
                'campaigns' => $groups->unique('campaign_id')->count(),
            ],
            'outcomes' => $outcomes,
            'daily' => $this->daily(),
            'campaigns' => $this->campaigns($groups),
            'agents' => $this->agents($groups),
        ];
    }

    /**
     * @return Builder<CallAttempt>
     */
    private function calls(): Builder
    {
        return CallAttempt::query()
            ->where('ended_at', '>=', $this->period->start())
            ->where('ended_at', '<', $this->period->end())
            ->when($this->filters['campaign'] !== null, fn (Builder $query) => $query
                ->whereIn('campaign_id', Campaign::query()->select('id')->where('ulid', $this->filters['campaign'])))
            ->when($this->filters['agent'] !== null, fn (Builder $query) => $query
                ->whereIn('agent_id', User::query()->select('id')->where('ulid', $this->filters['agent'])))
            ->when($this->filters['team'] !== null, fn (Builder $query) => $query
                ->whereIn('agent_id', User::query()->select('id')
                    ->whereHas('team', fn (Builder $team) => $team->where('ulid', $this->filters['team']))));
    }

    /**
     * @return Collection<int, covariant Group>
     */
    private function groups(): Collection
    {
        /** @var Collection<int, Group> */
        return $this->calls()->toBase()
            ->selectRaw('campaign_id, agent_id, outcome, count(*) as calls, sum(duration_seconds) as seconds')
            ->groupBy('campaign_id', 'agent_id', 'outcome')
            ->get();
    }

    /**
     * @param  Collection<int, covariant Group>  $groups
     * @return Counts
     */
    private function counts(Collection $groups): array
    {
        $of = fn (CallOutcome ...$outcomes): int => $this->sum(
            $groups->whereIn('outcome', array_map(fn (CallOutcome $outcome): string => $outcome->value, $outcomes)),
            'calls',
        );
        $cases = collect(CallOutcome::cases());
        $calls = $this->sum($groups, 'calls');
        $seconds = $this->sum($groups, 'seconds');

        return [
            'calls' => $calls,
            'reached' => $of(...$cases->filter(fn (CallOutcome $outcome) => $outcome->recordsAnswers())->values()->all()),
            'completed' => $of(CallOutcome::Completed),
            'refused' => $of(CallOutcome::Refused),
            'callbacks' => $of(CallOutcome::Callback),
            'unreached' => $of(...$cases->filter(fn (CallOutcome $outcome) => $outcome->isUnreached())->values()->all()),
            'talk_seconds' => $seconds,
            'average_duration_seconds' => $calls === 0 ? 0 : (int) round($seconds / $calls),
        ];
    }

    /**
     * @param  Collection<int, covariant Group>  $groups
     */
    private function sum(Collection $groups, string $column): int
    {
        return $groups->reduce(fn (int $total, object $group): int => $total + (int) ($column === 'calls' ? $group->calls : $group->seconds), 0);
    }

    /**
     * @param  Collection<int, covariant Group>  $groups
     * @return list<CampaignRow>
     */
    private function campaigns(Collection $groups): array
    {
        $byCampaign = $groups->groupBy(fn (object $group): int => (int) $group->campaign_id);

        $campaigns = Campaign::query()->whereKey($byCampaign->keys()->all())
            // Campagnes ouvertes encore sans appel : utiles au pilotage, hors détail d'un agent ou d'une équipe.
            ->when($this->steering && $this->filters['agent'] === null && $this->filters['team'] === null, fn (Builder $query) => $query
                ->orWhere(fn (Builder $open) => $open
                    ->whereIn('status', [CampaignStatus::Active->value, CampaignStatus::Paused->value])
                    ->when($this->filters['campaign'] !== null, fn (Builder $one) => $one->where('ulid', $this->filters['campaign']))))
            ->orderBy('name')
            ->get();

        $contacts = $this->steering ? $this->contacts($campaigns->modelKeys()) : null;

        $rows = [];
        foreach ($campaigns as $campaign) {
            $own = $byCampaign->get($campaign->id, new Collection);
            $rows[] = [
                'id' => $campaign->ulid,
                'name' => $campaign->name,
                'status' => ['value' => $campaign->status->value, 'label' => $campaign->status->label()],
                ...$this->counts($own),
                'agents' => $own->unique('agent_id')->count(),
                'contacts' => $contacts === null ? null : ($contacts[$campaign->id] ?? ['total' => 0, 'done' => 0]),
            ];
        }
        usort($rows, fn (array $a, array $b): int => $b['calls'] <=> $a['calls']); // tri stable : le nom départage

        return $rows;
    }

    /**
     * Avancement des listes (état actuel, indépendant de la période).
     *
     * @param  array<int, mixed>  $campaignIds
     * @return array<int, array{total: int, done: int}>
     */
    private function contacts(array $campaignIds): array
    {
        $final = array_values(array_map(
            fn (ContactStatus $status): string => $status->value,
            array_filter(ContactStatus::cases(), fn (ContactStatus $status): bool => $status->isFinal()),
        ));

        $rows = [];
        $counts = DB::table('campaign_contacts')->whereIn('campaign_id', $campaignIds)
            ->selectRaw('campaign_id, status, count(*) as total')->groupBy('campaign_id', 'status')->get();
        foreach ($counts as $count) {
            /** @var object{campaign_id: int|string, status: string, total: int|string} $count */
            $row = $rows[(int) $count->campaign_id] ?? ['total' => 0, 'done' => 0];
            $row['total'] += (int) $count->total;
            $row['done'] += in_array($count->status, $final, true) ? (int) $count->total : 0;
            $rows[(int) $count->campaign_id] = $row;
        }

        return $rows;
    }

    /**
     * @param  Collection<int, covariant Group>  $groups
     * @return list<AgentRow>
     */
    private function agents(Collection $groups): array
    {
        $byAgent = $groups->groupBy(fn (object $group): int => (int) $group->agent_id);

        $rows = [];
        foreach (User::query()->with('team')->whereKey($byAgent->keys()->all())->orderBy('name')->get() as $agent) {
            $own = $byAgent->get($agent->id, new Collection);
            $rows[] = [
                'id' => $agent->ulid,
                'name' => $agent->name,
                'team' => $agent->team === null ? null : ['id' => $agent->team->ulid, 'name' => $agent->team->name],
                ...$this->counts($own),
                'campaigns' => $own->unique('campaign_id')->count(),
            ];
        }
        usort($rows, fn (array $a, array $b): int => $b['calls'] <=> $a['calls']);

        return $rows;
    }

    /**
     * @return list<array{date: string, calls: int, completed: int}>
     */
    private function daily(): array
    {
        $counts = [];
        $rows = $this->calls()->toBase()
            ->selectRaw("to_char((ended_at at time zone ?)::date, 'YYYY-MM-DD') as day, count(*) as calls", [$this->period->timezone])
            ->selectRaw("count(*) filter (where outcome = 'completed') as completed")
            ->groupByRaw('1')
            ->get();
        foreach ($rows as $row) {
            /** @var object{day: string, calls: int|string, completed: int|string} $row */
            $counts[$row->day] = ['calls' => (int) $row->calls, 'completed' => (int) $row->completed];
        }

        return array_map(fn (string $day): array => [
            'date' => $day,
            'calls' => $counts[$day]['calls'] ?? 0,
            'completed' => $counts[$day]['completed'] ?? 0,
        ], $this->period->days());
    }
}
