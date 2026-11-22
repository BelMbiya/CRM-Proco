<?php

namespace App\Http\Controllers\Api\V1\Reporting;

use App\Contracts\SettingsRepository;
use App\Domain\Reporting\ReportingPeriod;
use App\Enums\Setting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reporting\ActivityRequest;
use App\Models\User;
use App\Queries\Reporting\AgentActivityQuery;
use App\Services\Reporting\AgentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ActivityController extends Controller
{
    public function __construct(
        private readonly AgentScope $scope,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * Activité d'un agent (moi par défaut).
     *
     * Résolus et clos (tickets distincts, attribués à l'auteur de la transition), créés, réponses
     * au client, tickets en cours, délai médian de résolution, tendance jour par jour.
     * Période : `from` / `to` (AAAA-MM-JJ ; défaut : aujourd'hui). `agent` : 404 hors périmètre.
     *
     * @response array{data: array{agent: array{id: string, name: string}, period: array{from: string, to: string}, totals: array{resolved: int, closed: int, created: int, replies: int, open_now: int}, resolution: array{median_minutes: int|null, sla_rate: int|null}, daily: list<array{date: string, resolved: int, closed: int}>}}
     */
    public function show(ActivityRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $agent = $actor;

        if ($request->filled('agent')) {
            $agent = User::query()->where('ulid', strtolower($request->string('agent')->toString()))->first();
            if ($agent === null || ! $this->scope->canView($actor, $agent)) {
                throw new NotFoundHttpException;
            }
        }

        $period = $this->period($request);

        return response()->json(['data' => [
            'agent' => ['id' => $agent->ulid, 'name' => $agent->name],
            'period' => $period->toArray(),
            ...(new AgentActivityQuery($period))->forAgent($agent),
        ]]);
    }

    /**
     * Activité par agent (superviseur : ses équipes ; qualité et administrateurs : tous).
     *
     * Triée par tickets résolus. `team` restreint à une équipe du périmètre. 200 agents au plus.
     *
     * @response array{data: list<array{id: string, name: string, team: array{id: string, name: string}|null, resolved: int, closed: int, created: int, replies: int, open_now: int}>, meta: array{period: array{from: string, to: string}}}
     */
    public function agents(ActivityRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->scope->canListOthers($actor), 403);

        $period = $this->period($request);
        $team = $request->filled('team') ? strtolower($request->string('team')->toString()) : null;
        $agents = $this->scope->visibleAgents($actor)
            ->when($team !== null, fn (Builder $query) => $query->whereHas('team', fn (Builder $scoped) => $scoped->where('ulid', $team)));

        return response()->json([
            'data' => (new AgentActivityQuery($period))->forAgents($agents),
            'meta' => ['period' => $period->toArray()],
        ]);
    }

    private function period(ActivityRequest $request): ReportingPeriod
    {
        return ReportingPeriod::resolve(
            $request->filled('from') ? $request->string('from')->toString() : null,
            $request->filled('to') ? $request->string('to')->toString() : null,
            (string) $this->settings->get(Setting::Timezone),
            defaultDays: 1,
        );
    }

    private function actor(ActivityRequest $request): User
    {
        /** @var User */
        return $request->user();
    }
}
