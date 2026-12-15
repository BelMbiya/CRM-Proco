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
use App\Services\Pv\CallPv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Résultats d'une campagne (US-3.6 à US-3.8) : appels passés, PV, rapport.
 */
class CampaignResultsController extends Controller
{
    private const RELATIONS = ['agent:id,ulid,name', 'contact.customer:id,ulid,name,name_pending', 'ticket:id,ulid,reference', 'answers'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Appels passés, les plus récents d'abord (curseur, `per_page` 10, 20 ou 50 ; `meta.total`). Filtres : période, agent, issue.
     * Pilotage : tous les appels ; agent : uniquement les siens.
     */
    public function index(CampaignResultsRequest $request, Campaign $campaign): AnonymousResourceCollection
    {
        $query = $this->query($campaign, $request->filters())->build();
        $total = $query->clone()->count();

        $calls = $query
            ->with(self::RELATIONS)
            ->orderByDesc('call_attempts.id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return CallAttemptResource::collection($calls)->additional(['meta' => ['total' => $total]]);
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
     * PV d'un appel en Excel (mêmes droits et même contenu que le PV PDF).
     */
    public function pvExcel(Request $request, Campaign $campaign, CallAttempt $attempt, CallPv $pv, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('viewCall', [$campaign, $attempt]);
        $audit->record('campaign.call-pv-generated', target: $campaign, metadata: ['call' => $attempt->ulid, 'format' => 'xlsx'], actor: $request->user());

        return $pv->download($attempt->load([...self::RELATIONS, 'questionnaireVersion.questionnaire']), $campaign);
    }

    /**
     * Rapport : issues, répartition des réponses par question, note moyenne, productivité par agent.
     *
     * @response array{data: array{calls: int, outcomes: array<string, int>, questions: list<array{key: string, label: string, type: string, answered: int, options: list<array{key: string, label: string, count: int}>, average: float|null, distribution: list<array{value: int|float, count: int}>}>, agents: list<array{id: string, name: string, calls: int, completed: int, average_duration_seconds: int}>}}
     */
    public function report(CampaignResultsRequest $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('manage', Campaign::class);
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
