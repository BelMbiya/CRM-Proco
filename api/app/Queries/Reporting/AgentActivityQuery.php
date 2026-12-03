<?php

namespace App\Queries\Reporting;

use App\Domain\Reporting\ReportingPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Activité des agents (US-2.8), en SQL agrégé sur des index dédiés.
 *
 * Définitions (stables, documentées dans le rapport) :
 * - résolus / clos : tickets DISTINCTS passés à ce statut par l'agent pendant la période
 *   (auteur de la transition dans l'historique, et non l'assigné) ;
 * - créés : tickets saisis par l'agent ; réponses : commentaires publics (hors notes internes) ;
 * - en cours : tickets ouverts qui lui sont assignés maintenant (indépendant de la période).
 */
final class AgentActivityQuery
{
    private const OPEN = ['new', 'assigned', 'in_progress', 'waiting_customer', 'waiting_third_party'];

    public const MAX_AGENTS = 200;

    public function __construct(private readonly ReportingPeriod $period) {}

    /**
     * @return array{totals: array{resolved: int, closed: int, created: int, replies: int, open_now: int}, resolution: array{median_minutes: int|null, sla_rate: int|null}, daily: list<array{date: string, resolved: int, closed: int}>}
     */
    public function forAgent(User $agent): array
    {
        $row = $this->totals([$agent->id])->get($agent->id, []);

        return [
            'totals' => [
                'resolved' => $row['resolved'] ?? 0,
                'closed' => $row['closed'] ?? 0,
                'created' => $row['created'] ?? 0,
                'replies' => $row['replies'] ?? 0,
                'open_now' => $row['open_now'] ?? 0,
            ],
            'resolution' => $this->resolution($agent->id),
            'daily' => $this->daily($agent->id),
        ];
    }

    /**
     * @param  Builder<User>  $agents  périmètre déjà restreint (AgentScope)
     * @return list<array{id: string, name: string, team: array{id: string, name: string}|null, resolved: int, closed: int, created: int, replies: int, open_now: int}>
     */
    public function forAgents(Builder $agents): array
    {
        $users = $agents->with('team')->orderBy('name')->limit(self::MAX_AGENTS)->get();
        /** @var list<int> $ids */
        $ids = $users->modelKeys();
        $totals = $this->totals($ids);

        /** @var list<array{id: string, name: string, team: array{id: string, name: string}|null, resolved: int, closed: int, created: int, replies: int, open_now: int}> $rows */
        $rows = $users
            ->map(function (User $user) use ($totals): array {
                $row = $totals->get($user->id, []);

                return [
                    'id' => $user->ulid,
                    'name' => $user->name,
                    'team' => $user->team === null ? null : ['id' => $user->team->ulid, 'name' => $user->team->name],
                    'resolved' => $row['resolved'] ?? 0,
                    'closed' => $row['closed'] ?? 0,
                    'created' => $row['created'] ?? 0,
                    'replies' => $row['replies'] ?? 0,
                    'open_now' => $row['open_now'] ?? 0,
                ];
            })
            ->sortBy([['resolved', 'desc'], ['closed', 'desc'], ['name', 'asc']])
            ->values()
            ->all();

        return $rows;
    }

    /**
     * Quatre requêtes groupées, quel que soit le nombre d'agents (pas de N+1).
     *
     * @param  list<int>  $ids
     * @return Collection<int, array<string, int>>
     */
    private function totals(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        /** @var array<int, array<string, int>> $rows */
        $rows = [];
        $add = function (iterable $results, ?string $metric = null) use (&$rows): void {
            foreach ($results as $result) {
                /** @var object{agent: int|string, total: int|string, metric?: string} $result */
                $rows[(int) $result->agent][$metric ?? (string) ($result->metric ?? '')] = (int) $result->total;
            }
        };

        $add($this->transitions()->whereIn('h.actor_id', $ids)
            ->selectRaw('h.actor_id as agent, h.to_status as metric, count(distinct h.ticket_id) as total')
            ->groupBy('h.actor_id', 'h.to_status')->get());

        $add(DB::table('tickets')->whereIn('created_by', $ids)
            ->where('created_at', '>=', $this->period->start())->where('created_at', '<', $this->period->end())
            ->selectRaw('created_by as agent, count(*) as total')->groupBy('created_by')->get(), 'created');

        $add(DB::table('ticket_comments')->whereIn('author_id', $ids)->where('is_internal', false)
            ->where('created_at', '>=', $this->period->start())->where('created_at', '<', $this->period->end())
            ->selectRaw('author_id as agent, count(*) as total')->groupBy('author_id')->get(), 'replies');

        $add(DB::table('tickets')->whereIn('assignee_id', $ids)->whereIn('status', self::OPEN)
            ->selectRaw('assignee_id as agent, count(*) as total')->groupBy('assignee_id')->get(), 'open_now');

        return collect($rows);
    }

    /**
     * Délai médian (création → résolution par l'agent) et part des résolutions dans le délai SLA.
     *
     * @return array{median_minutes: int|null, sla_rate: int|null}
     */
    private function resolution(int $agentId): array
    {
        // Dernière résolution de chaque ticket par l'agent dans la période.
        $resolutions = $this->transitions()->where('h.actor_id', $agentId)->where('h.to_status', 'resolved')
            ->selectRaw('h.ticket_id, max(h.created_at) as resolved_at')->groupBy('h.ticket_id');

        $row = DB::query()->fromSub($resolutions, 'r')
            ->join('tickets as t', 't.id', '=', 'r.ticket_id')
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from r.resolved_at - t.created_at)) / 60 as median_minutes')
            ->selectRaw('count(*) filter (where t.resolution_due_at is not null) as with_target')
            ->selectRaw('count(*) filter (where r.resolved_at <= t.resolution_due_at) as met')
            ->sole(); // un agrégat sans GROUP BY renvoie toujours exactement une ligne

        $median = $row->median_minutes ?? null;
        $withTarget = (int) ($row->with_target ?? 0);

        return [
            'median_minutes' => $median === null ? null : (int) round((float) $median),
            'sla_rate' => $withTarget === 0 ? null : (int) round(100 * (int) ($row->met ?? 0) / $withTarget),
        ];
    }

    /**
     * @return list<array{date: string, resolved: int, closed: int}>
     */
    private function daily(int $agentId): array
    {
        /** @var array<string, array<string, int>> $counts */
        $counts = [];
        $rows = $this->transitions()->where('h.actor_id', $agentId)
            ->selectRaw("to_char((h.created_at at time zone ?)::date, 'YYYY-MM-DD') as day, h.to_status as metric, count(distinct h.ticket_id) as total", [$this->period->timezone])
            ->groupByRaw('1, 2')
            ->get();

        foreach ($rows as $row) {
            /** @var object{day: string, metric: string, total: int|string} $row */
            $counts[$row->day][$row->metric] = (int) $row->total;
        }

        return array_map(fn (string $day): array => [
            'date' => $day,
            'resolved' => $counts[$day]['resolved'] ?? 0,
            'closed' => $counts[$day]['closed'] ?? 0,
        ], $this->period->days());
    }

    /**
     * Transitions vers « résolu » ou « clos » dans la période (index ticket_status_histories_actor_activity).
     */
    private function transitions(): QueryBuilder
    {
        return DB::table('ticket_status_histories as h')
            ->whereIn('h.to_status', ['resolved', 'closed'])
            ->where('h.created_at', '>=', $this->period->start())
            ->where('h.created_at', '<', $this->period->end());
    }
}
