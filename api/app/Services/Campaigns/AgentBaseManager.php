<?php

namespace App\Services\Campaigns;

use App\Domain\Campaign\AssignmentPlan;
use App\Enums\Permission;
use App\Exceptions\Http\ProblemException;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bases d'appel par agent (US-B1, US-B2) : qui peut recevoir des numéros, répartition des numéros
 * non attribués, retrait de la base d'un agent, compteurs.
 *
 * Concurrence ⚡ : répartitions et retraits d'une même campagne sont sérialisés par un verrou
 * consultatif transactionnel (pg_advisory_xact_lock) ; la répartition elle-même est UN seul
 * `UPDATE … WHERE assigned_to IS NULL` : un numéro attribué entre-temps (par un agent qui le
 * compose) n'est jamais réattribué.
 */
class AgentBaseManager
{
    /** Espace de noms du verrou consultatif (2e clé : identifiant de la campagne). */
    private const LOCK_NAMESPACE = 4201;

    public const MODE_EQUAL = 'equal';

    public const MODE_BALANCE = 'balance';

    /** Statuts encore à traiter : seuls ceux-là se répartissent ou se retirent. */
    private const OPEN_STATUSES = ['pending', 'in_progress', 'callback'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Agents qui peuvent recevoir une base : actifs, droit d'appeler, membres d'une équipe affectée.
     * Même règle que le poste d'appel (CampaignPolicy::callBlocker).
     *
     * @return Builder<User>
     */
    public function eligible(Campaign $campaign): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('team_id', $campaign->teams()->select('teams.id'))
            ->permission(Permission::CampaignsCall->value);
    }

    /**
     * Vue du pilotage : numéros non attribués, et chaque agent (éligible, ou ayant une base) avec ses compteurs.
     *
     * @return array{unassigned: int, teams: list<array{id: string, name: string, eligible: int}>, agents: list<array{id: string, name: string, username: string, team: array{id: string, name: string}|null, eligible: bool, total: int, remaining: int, callbacks: int, done: int}>}
     */
    public function overview(Campaign $campaign): array
    {
        $counts = DB::table('campaign_contacts')
            ->where('campaign_id', $campaign->id)
            ->whereNotNull('assigned_to')
            ->groupBy('assigned_to')
            ->selectRaw("assigned_to,
                count(*) AS total,
                count(*) FILTER (WHERE status IN ('pending', 'in_progress')) AS remaining,
                count(*) FILTER (WHERE status = 'callback') AS callbacks")
            ->get()
            ->keyBy('assigned_to');

        $eligibleIds = $this->eligible($campaign)->pluck('id')->all();
        // Appartenance en O(1) : l'aperçu reste linéaire, même avec un millier d'agents.
        $isEligible = array_flip($eligibleIds);
        $users = User::query()
            ->whereIn('id', array_values(array_unique([...$eligibleIds, ...$counts->keys()->map(fn ($id) => (int) $id)->all()])))
            ->orderBy('name')
            ->get(['id', 'ulid', 'name', 'username', 'team_id']);
        $teamIds = array_values(array_unique(array_filter(array_map(fn (User $user) => $user->team_id, $users->all()))));
        $teamNames = Team::query()->whereIn('id', [...$teamIds, ...$campaign->teams()->pluck('teams.id')->all()])->get(['id', 'ulid', 'name'])->keyBy('id');
        $eligibleByTeam = array_count_values(array_map(
            fn (User $user): int => (int) $user->team_id,
            array_values(array_filter($users->all(), fn (User $user) => isset($isEligible[$user->id]))),
        ));

        $agents = array_values(array_map(function (User $user) use ($counts, $isEligible, $teamNames): array {
            $row = $counts->get($user->id);
            $total = (int) ($row->total ?? 0);
            $remaining = (int) ($row->remaining ?? 0);
            $callbacks = (int) ($row->callbacks ?? 0);

            return [
                'id' => $user->ulid,
                'name' => $user->name,
                'username' => $user->username,
                'team' => ($team = $teamNames->get($user->team_id)) === null ? null : ['id' => $team->ulid, 'name' => $team->name],
                'eligible' => isset($isEligible[$user->id]),
                'total' => $total,
                'remaining' => $remaining,
                'callbacks' => $callbacks,
                'done' => $total - $remaining - $callbacks,
            ];
        }, $users->all()));

        $teams = array_values(array_map(fn (Team $team): array => [
            'id' => $team->ulid,
            'name' => $team->name,
            'eligible' => $eligibleByTeam[$team->id] ?? 0,
        ], $campaign->teams()->orderBy('name')->get(['teams.id', 'teams.ulid', 'teams.name'])->all()));

        return ['unassigned' => $this->pool($campaign, null)->count(), 'teams' => $teams, 'agents' => $agents];
    }

    /**
     * Répartir les numéros non attribués (d'un import, si précisé) entre des agents.
     * `dryRun` : calcule l'aperçu sans rien modifier.
     *
     * @param  Collection<int, User>  $agents  agents éligibles, dans l'ordre choisi
     * @return list<array{agent_id: string, name: string, count: int}>
     */
    public function distribute(User $actor, Campaign $campaign, Collection $agents, string $mode, bool $dryRun = false, ?int $importId = null): array
    {
        $this->ensureOpen($campaign);

        return DB::transaction(function () use ($actor, $campaign, $agents, $mode, $dryRun, $importId): array {
            $this->lock($campaign);

            $available = $this->pool($campaign, $importId)->count();
            $ids = array_values(array_map(fn (User $agent): int => $agent->id, $agents->all()));
            $plan = $mode === self::MODE_BALANCE
                ? AssignmentPlan::balanced($available, $this->remaining($campaign, $ids))
                : AssignmentPlan::equal($available, $ids);

            if (! $dryRun && $available > 0) {
                $this->apply($campaign, $plan, $importId);

                if ($importId === null) {
                    $this->audit->record('campaign.contacts-distributed', target: $campaign, metadata: [
                        'mode' => $mode,
                        'allocations' => $agents->mapWithKeys(fn (User $agent) => [$agent->ulid => $plan[$agent->id]])->all(),
                    ], actor: $actor);
                }
            }

            return array_values(array_map(fn (User $agent): array => [
                'agent_id' => $agent->ulid,
                'name' => $agent->name,
                'count' => $plan[$agent->id],
            ], $agents->all()));
        });
    }

    /** Attribuer d'un bloc les numéros non attribués d'un import à un agent. */
    public function assignImport(Campaign $campaign, User $agent, int $importId): void
    {
        DB::transaction(function () use ($campaign, $agent, $importId): void {
            $this->lock($campaign);
            $this->apply($campaign, [$agent->id => PHP_INT_MAX], $importId);
        });
    }

    /**
     * Retirer la base restante d'un agent (absence, départ) : ses numéros non terminés redeviennent
     * non attribués. Un appel en cours se conclut normalement (la réservation est conservée).
     */
    public function release(User $actor, Campaign $campaign, User $agent): int
    {
        $this->ensureOpen($campaign);

        return DB::transaction(function () use ($actor, $campaign, $agent): int {
            $this->lock($campaign);

            $released = DB::table('campaign_contacts')
                ->where('campaign_id', $campaign->id)
                ->where('assigned_to', $agent->id)
                ->whereIn('status', self::OPEN_STATUSES)
                ->update(['assigned_to' => null, 'assigned_at' => null, 'updated_at' => now()]);

            $this->audit->record('campaign.base-released', target: $campaign, metadata: ['agent' => $agent->ulid, 'released' => $released], actor: $actor);

            return $released;
        });
    }

    /**
     * Compteurs de la base d'un agent (poste d'appel).
     *
     * @return array{total: int, to_call: int, callbacks: int, done: int}
     */
    public function base(User $agent, Campaign $campaign): array
    {
        $row = DB::table('campaign_contacts')
            ->where('campaign_id', $campaign->id)
            ->where('assigned_to', $agent->id)
            ->selectRaw("count(*) AS total,
                count(*) FILTER (WHERE status IN ('pending', 'in_progress')) AS to_call,
                count(*) FILTER (WHERE status = 'callback') AS callbacks")
            ->first();

        $total = (int) ($row->total ?? 0);
        $toCall = (int) ($row->to_call ?? 0);
        $callbacks = (int) ($row->callbacks ?? 0);

        return ['total' => $total, 'to_call' => $toCall, 'callbacks' => $callbacks, 'done' => $total - $toCall - $callbacks];
    }

    /**
     * Numéros répartissables : non attribués, encore à traiter ; un appel « en cours » dont le
     * bail a expiré (agent parti) l'est aussi.
     */
    private function pool(Campaign $campaign, ?int $importId): \Illuminate\Database\Query\Builder
    {
        return DB::table('campaign_contacts')
            ->where('campaign_id', $campaign->id)
            ->whereNull('assigned_to')
            ->where(fn ($query) => $query
                ->whereIn('status', ['pending', 'callback'])
                ->orWhere(fn ($q) => $q->where('status', 'in_progress')->where('reserved_until', '<', CarbonImmutable::now())))
            ->when($importId !== null, fn ($query) => $query->where('import_id', $importId));
    }

    /**
     * Applique le plan en UNE requête : les numéros du réservoir, numérotés, sont attribués par
     * tranches consécutives. `WHERE assigned_to IS NULL` : jamais de réattribution.
     *
     * @param  array<int, int>  $plan  agent => nombre
     */
    private function apply(Campaign $campaign, array $plan, ?int $importId): void
    {
        $ranges = [];
        $bindings = [];
        $start = 1;
        foreach ($plan as $agentId => $count) {
            if ($count <= 0) {
                continue;
            }
            $end = $count === PHP_INT_MAX ? PHP_INT_MAX : $start + $count - 1;
            $ranges[] = '(?::bigint, ?::bigint, ?::bigint)';
            array_push($bindings, $agentId, $start, $end);
            $start = $end === PHP_INT_MAX ? $end : $end + 1;
        }
        if ($ranges === []) {
            return;
        }

        $pool = $this->pool($campaign, $importId)->select('id')->selectRaw('row_number() OVER (ORDER BY id) AS rn');
        $now = CarbonImmutable::now();

        DB::update(
            'WITH pool AS ('.$pool->toSql().'),
                  quota (agent_id, lo, hi) AS (VALUES '.implode(', ', $ranges).")
             UPDATE campaign_contacts c SET
                assigned_to = q.agent_id,
                assigned_at = ?,
                status = CASE WHEN c.status = 'in_progress' THEN (CASE WHEN c.callback_at IS NULL THEN 'pending' ELSE 'callback' END) ELSE c.status END,
                reserved_by = CASE WHEN c.status = 'in_progress' THEN NULL ELSE c.reserved_by END,
                reserved_until = CASE WHEN c.status = 'in_progress' THEN NULL ELSE c.reserved_until END,
                updated_at = ?
             FROM pool p JOIN quota q ON p.rn BETWEEN q.lo AND q.hi
             WHERE c.id = p.id AND c.assigned_to IS NULL",
            [...$pool->getBindings(), ...$bindings, $now, $now],
        );
    }

    /**
     * @param  list<int>  $agentIds
     * @return array<int, int> agent => numéros restants
     */
    private function remaining(Campaign $campaign, array $agentIds): array
    {
        $counts = DB::table('campaign_contacts')
            ->where('campaign_id', $campaign->id)
            ->whereIn('assigned_to', $agentIds)
            ->whereIn('status', self::OPEN_STATUSES)
            ->groupBy('assigned_to')
            ->selectRaw('assigned_to, count(*) AS total')
            ->pluck('total', 'assigned_to');

        $remaining = [];
        foreach ($agentIds as $id) {
            $remaining[$id] = (int) ($counts[$id] ?? 0);
        }

        return $remaining;
    }

    private function lock(Campaign $campaign): void
    {
        DB::statement('SELECT pg_advisory_xact_lock(?, ?)', [self::LOCK_NAMESPACE, $campaign->id]);
    }

    private function ensureOpen(Campaign $campaign): void
    {
        if (! $campaign->status->isEditable()) {
            throw ProblemException::campaignClosed();
        }
    }
}
