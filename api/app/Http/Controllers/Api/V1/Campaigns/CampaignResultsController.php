<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\CampaignResultsRequest;
use App\Http\Resources\Campaigns\CallAttemptResource;
use App\Http\Resources\Campaigns\CallRecordResource;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Queries\Campaigns\CampaignCallsQuery;
use App\Queries\Campaigns\CampaignReport;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Résultats d'une campagne (US-3.6 à US-3.8) : appels passés, PV, rapport.
 */
class CampaignResultsController extends Controller
{
    private const RELATIONS = ['agent:id,ulid,name', 'contact.customer:id,ulid,name', 'ticket:id,ulid,reference', 'answers'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Appels passés, les plus récents d'abord (curseur). Filtres : période, agent, issue.
     */
    public function index(CampaignResultsRequest $request, Campaign $campaign): AnonymousResourceCollection
    {
        $calls = $this->query($campaign, $request->filters())->build()
            ->with(self::RELATIONS)
            ->orderByDesc('call_attempts.id')
            ->cursorPaginate(50);

        return CallAttemptResource::collection($calls);
    }

    /**
     * Un appel et tout le contenu de son PV (version exacte du questionnaire posée).
     * Pilotage, ou l'agent qui l'a passé ; sinon 404.
     */
    public function show(Campaign $campaign, CallAttempt $attempt): CallRecordResource
    {
        Gate::authorize('viewCall', [$campaign, $attempt]);

        return new CallRecordResource($attempt->load([...self::RELATIONS, 'questionnaireVersion.questionnaire']), $campaign);
    }

    /**
     * Tracer la génération du PV d'un appel (le PDF est produit dans le navigateur).
     */
    public function pv(Request $request, Campaign $campaign, CallAttempt $attempt, AuditLogger $audit): Response
    {
        Gate::authorize('viewCall', [$campaign, $attempt]);
        $audit->record('campaign.call-pv-generated', target: $campaign, metadata: ['call' => $attempt->ulid], actor: $request->user());

        return response()->noContent();
    }

    /**
     * Rapport : issues, répartition des réponses par question, note moyenne, productivité par agent.
     *
     * @response array{data: array{calls: int, outcomes: array<string, int>, questions: list<array{key: string, label: string, type: string, answered: int, options: list<array{key: string, label: string, count: int}>, average: float|null}>, agents: list<array{id: string, name: string, calls: int, completed: int, average_duration_seconds: int}>}}
     */
    public function report(CampaignResultsRequest $request, Campaign $campaign): JsonResponse
    {
        $campaign->loadMissing('questionnaireVersion');

        return response()->json(['data' => (new CampaignReport($campaign, $this->query($campaign, $request->filters())))->run()]);
    }

    /**
     * @param  array{from: string|null, to: string|null, agent: string|null, outcome: string|null}  $filters
     */
    private function query(Campaign $campaign, array $filters): CampaignCallsQuery
    {
        return new CampaignCallsQuery($campaign, $filters, (string) $this->settings->get(Setting::Timezone));
    }
}
