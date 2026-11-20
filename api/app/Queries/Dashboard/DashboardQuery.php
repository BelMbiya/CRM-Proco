<?php

namespace App\Queries\Dashboard;

use App\Domain\Ticket\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\TicketVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord (US-2.5), calculés en SQL sur le périmètre VISIBLE de
 * l'utilisateur (TicketVisibility : la même règle que la file et l'export).
 *
 * Choix : agrégats en direct sur les index existants (et non vues matérialisées) — une vue
 * précalculée ne peut pas appliquer la visibilité propre à chaque utilisateur. Le résultat est mis
 * en cache 60 s par utilisateur et filtres (voir DashboardController).
 */
final class DashboardQuery
{
    private const OPEN = ['new', 'assigned', 'in_progress', 'waiting_customer', 'waiting_third_party'];

    private readonly CarbonImmutable $start;

    private readonly CarbonImmutable $end;

    public function __construct(
        private readonly User $user,
        private readonly CarbonImmutable $from,
        private readonly CarbonImmutable $to,
        private readonly string $timezone,
        private readonly ?string $team = null,
        private readonly ?string $category = null,
    ) {
        // Bornes de la période en heure locale de l'entreprise, converties en UTC.
        $this->start = CarbonImmutable::parse($from->format('Y-m-d'), $timezone)->startOfDay()->utc();
        $this->end = CarbonImmutable::parse($to->format('Y-m-d'), $timezone)->addDay()->startOfDay()->utc();
    }

    /**
     * @return array<string, mixed>
     */
    public function run(): array
    {
        return [
            'period' => [
                'from' => $this->from->format('Y-m-d'),
                'to' => $this->to->format('Y-m-d'),
                'created' => $this->created()->count(),
                'resolved' => $this->resolved()->count(),
            ],
            'open' => $this->open(),
            'daily' => $this->daily(),
            'sla' => $this->sla(),
            'time_in_status' => $this->timeInStatus(),
            'workload' => $this->workload(),
            'categories' => $this->categories(),
        ];
    }

    /**
     * @return Builder<Ticket>
     */
    private function base(): Builder
    {
        $query = TicketVisibility::apply(Ticket::query(), $this->user);

        if ($this->team !== null) {
            $query->whereIn('tickets.team_id', fn (QueryBuilder $q) => $q->select('id')->from('teams')->where('ulid', $this->team));
        }

        if ($this->category !== null) {
            $query->whereIn('tickets.category_id', fn (QueryBuilder $q) => $q->select('c.id')
                ->from('ticket_categories as c')
                ->leftJoin('ticket_categories as p', 'p.id', '=', 'c.parent_id')
                ->where('c.ulid', $this->category)
                ->orWhere('p.ulid', $this->category));
        }

        return $query;
    }

    /** @return Builder<Ticket> */
    private function created(): Builder
    {
        return $this->base()->where('tickets.created_at', '>=', $this->start)->where('tickets.created_at', '<', $this->end);
    }

    /** @return Builder<Ticket> */
    private function resolved(): Builder
    {
        return $this->base()->whereNotNull('tickets.resolved_at')
            ->where('tickets.resolved_at', '>=', $this->start)->where('tickets.resolved_at', '<', $this->end);
    }

    /**
     * Instantané de la file ouverte (indépendant de la période).
     *
     * @return array{total: int, by_status: array<string, int>, by_priority: array<string, int>, unassigned: int, breached: int}
     */
    private function open(): array
    {
        $open = fn () => $this->base()->whereIn('tickets.status', self::OPEN);

        /** @var array<string, int> $byStatus */
        $byStatus = $open()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($v) => (int) $v)->all();
        /** @var array<string, int> $byPriority */
        $byPriority = $open()->toBase()->selectRaw('priority, count(*) as total')->groupBy('priority')->pluck('total', 'priority')->map(fn ($v) => (int) $v)->all();

        return [
            'total' => array_sum($byStatus),
            'by_status' => $byStatus,
            'by_priority' => $byPriority,
            'unassigned' => $open()->whereNull('tickets.assignee_id')->count(),
            'breached' => $open()->where(fn (Builder $q) => $q
                ->where(fn (Builder $fr) => $fr->whereNotNull('tickets.first_response_breached_at')->whereNull('tickets.first_response_at'))
                ->orWhereNotNull('tickets.resolution_breached_at'))->count(),
        ];
    }

    /**
     * Entrées et résolutions par jour (jours de l'entreprise), jours sans activité inclus.
     *
     * @return list<array{date: string, created: int, resolved: int}>
     */
    private function daily(): array
    {
        $day = 'to_char((%s AT TIME ZONE ?)::date, \'YYYY-MM-DD\')';

        /** @var array<string, int> $created */
        $created = $this->created()->toBase()
            ->selectRaw(sprintf($day, 'tickets.created_at').' as day, count(*) as total', [$this->timezone])
            ->groupBy('day')->pluck('total', 'day')->all();
        /** @var array<string, int> $resolved */
        $resolved = $this->resolved()->toBase()
            ->selectRaw(sprintf($day, 'tickets.resolved_at').' as day, count(*) as total', [$this->timezone])
            ->groupBy('day')->pluck('total', 'day')->all();

        $series = [];
        for ($date = $this->from; $date <= $this->to; $date = $date->addDay()) {
            $key = $date->format('Y-m-d');
            $series[] = ['date' => $key, 'created' => (int) ($created[$key] ?? 0), 'resolved' => (int) ($resolved[$key] ?? 0)];
        }

        return $series;
    }

    /**
     * @return array{first_response_rate: float|null, resolution_rate: float|null, avg_first_response_minutes: int|null, median_resolution_minutes: int|null}
     */
    private function sla(): array
    {
        $first = $this->created()->toBase()
            ->whereNotNull('tickets.first_response_at')->whereNotNull('tickets.first_response_due_at')
            ->selectRaw('count(*) as total')
            ->selectRaw('count(*) filter (where tickets.first_response_at <= tickets.first_response_due_at) as met')
            ->selectRaw('avg(extract(epoch from tickets.first_response_at - tickets.created_at)) / 60 as avg_minutes')
            ->first();

        $resolution = $this->resolved()->toBase()
            ->selectRaw('count(*) filter (where tickets.resolution_due_at is not null) as total')
            ->selectRaw('count(*) filter (where tickets.resolved_at <= tickets.resolution_due_at) as met')
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from tickets.resolved_at - tickets.created_at)) / 60 as median_minutes')
            ->first();

        $rate = function (?object $row): ?float {
            $values = (array) $row;
            $total = (int) ($values['total'] ?? 0);

            return $total > 0 ? round((int) ($values['met'] ?? 0) * 100 / $total, 1) : null;
        };

        return [
            'first_response_rate' => $rate($first),
            'resolution_rate' => $rate($resolution),
            'avg_first_response_minutes' => $first?->avg_minutes !== null ? (int) round((float) $first->avg_minutes) : null,
            'median_resolution_minutes' => $resolution?->median_minutes !== null ? (int) round((float) $resolution->median_minutes) : null,
        ];
    }

    /**
     * Temps moyen passé dans chaque statut, d'après le tracking des statuts de la période.
     *
     * @return list<array{status: string, label: string, avg_minutes: int, transitions: int}>
     */
    private function timeInStatus(): array
    {
        $rows = DB::table('ticket_status_histories as h')
            ->whereIn('h.ticket_id', $this->base()->select('tickets.id'))
            ->whereNotNull('h.from_status')->whereNotNull('h.duration_seconds')
            ->where('h.created_at', '>=', $this->start)->where('h.created_at', '<', $this->end)
            ->selectRaw('h.from_status as status, avg(h.duration_seconds) / 60 as avg_minutes, count(*) as transitions')
            ->groupBy('h.from_status')
            ->get()
            ->keyBy('status');

        $result = [];
        foreach (TicketStatus::cases() as $status) {
            $row = $rows->get($status->value);
            if ($row !== null) {
                $result[] = [
                    'status' => $status->value,
                    'label' => $status->label(),
                    'avg_minutes' => (int) round((float) $row->avg_minutes),
                    'transitions' => (int) $row->transitions,
                ];
            }
        }

        return $result;
    }

    /**
     * Charge par agent : tickets ouverts assignés et résolus sur la période (20 premiers).
     *
     * @return list<array{id: string, name: string, open: int, resolved: int}>
     */
    private function workload(): array
    {
        $open = "'".implode("','", self::OPEN)."'";

        $rows = $this->base()->toBase()
            ->join('users', 'users.id', '=', 'tickets.assignee_id')
            ->selectRaw('users.ulid as id, users.name as name')
            ->selectRaw("count(*) filter (where tickets.status in ({$open})) as open")
            ->selectRaw('count(*) filter (where tickets.resolved_at >= ? and tickets.resolved_at < ?) as resolved', [$this->start, $this->end])
            ->groupBy('users.ulid', 'users.name')
            ->havingRaw("count(*) filter (where tickets.status in ({$open})) > 0 or count(*) filter (where tickets.resolved_at >= ? and tickets.resolved_at < ?) > 0", [$this->start, $this->end])
            ->orderByDesc('open')->orderBy('users.name')
            ->limit(20)
            ->get()
            ->map(fn (object $row) => ['id' => (string) $row->id, 'name' => (string) $row->name, 'open' => (int) $row->open, 'resolved' => (int) $row->resolved])
            ->values()->all();

        return array_values($rows);
    }

    /**
     * Plaintes de la période par catégorie principale (10 premières).
     *
     * @return list<array{id: string, name: string, created: int}>
     */
    private function categories(): array
    {
        $rows = $this->created()->toBase()
            ->join('ticket_categories as c', 'c.id', '=', 'tickets.category_id')
            ->join('ticket_categories as root', 'root.id', '=', DB::raw('coalesce(c.parent_id, c.id)'))
            ->selectRaw('root.ulid as id, root.name as name, count(*) as created')
            ->groupBy('root.ulid', 'root.name')
            ->orderByDesc('created')
            ->limit(10)
            ->get()
            ->map(fn (object $row) => ['id' => (string) $row->id, 'name' => (string) $row->name, 'created' => (int) $row->created])
            ->values()->all();

        return array_values($rows);
    }
}
