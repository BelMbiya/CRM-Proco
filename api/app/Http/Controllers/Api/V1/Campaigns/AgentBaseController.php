<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\DistributeContactsRequest;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Campaigns\AgentBaseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Bases d'appel par agent (US-B2) : vue du pilotage, répartition, retrait. Réservé à `campaigns.manage`
 * (superviseur, qualité, administration).
 */
class AgentBaseController extends Controller
{
    public function __construct(private readonly AgentBaseManager $bases) {}

    /**
     * Numéros non attribués et base de chaque agent (éligible, ou ayant encore des numéros).
     *
     * @response array{data: array{unassigned: int, teams: list<array{id: string, name: string, eligible: int}>, agents: list<array{id: string, name: string, username: string, team: array{id: string, name: string}|null, eligible: bool, total: int, remaining: int, callbacks: int, done: int}>}}
     */
    public function index(Campaign $campaign): JsonResponse
    {
        Gate::authorize('manage', Campaign::class);

        return response()->json(['data' => $this->bases->overview($campaign)]);
    }

    /**
     * Répartir les numéros non attribués entre des agents (parts égales ou équilibrage).
     * `dry_run` : aperçu, rien n'est modifié.
     *
     * @response array{data: array{applied: bool, allocations: list<array{agent_id: string, name: string, count: int}>}}
     */
    public function store(DistributeContactsRequest $request, Campaign $campaign): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $allocations = $this->bases->distribute($actor, $campaign, $request->agents(), $request->mode(), $request->dryRun());

        return response()->json(['data' => ['applied' => ! $request->dryRun(), 'allocations' => $allocations]]);
    }

    /**
     * Retirer la base restante d'un agent : ses numéros non terminés redeviennent non attribués.
     *
     * @response array{data: array{released: int}}
     */
    public function destroy(Request $request, Campaign $campaign, User $agent): JsonResponse
    {
        Gate::authorize('manage', Campaign::class);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => ['released' => $this->bases->release($actor, $campaign, $agent)]]);
    }
}
