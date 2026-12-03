<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\CampaignTransition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\StoreCampaignRequest;
use App\Http\Requests\Campaigns\UpdateCampaignRequest;
use App\Http\Resources\Campaigns\CampaignResource;
use App\Models\Campaign;
use App\Models\User;
use App\Policies\CampaignPolicy;
use App\Services\Campaigns\CampaignManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Campagnes d'appels sortants (US-3.3).
 */
class CampaignController extends Controller
{
    private const RELATIONS = ['teams', 'questionnaireVersion.questionnaire'];

    public function __construct(private readonly CampaignManager $manager) {}

    /**
     * Campagnes visibles : toutes pour qui pilote, celles lancées de son équipe pour un agent.
     * `filter[status]` : draft, active, paused, completed, archived.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Campaign::class);
        $request->validate(['filter.status' => ['sometimes', 'string', Rule::enum(CampaignStatus::class)]]);

        /** @var User $actor */
        $actor = $request->user();

        return CampaignResource::collection(
            CampaignPolicy::scope(Campaign::query(), $actor)
                ->with(self::RELATIONS)
                ->when($request->filled('filter.status'), fn ($query) => $query->where('status', $request->string('filter.status')->toString()))
                ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 WHEN 'draft' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END")
                ->orderByDesc('created_at')
                ->limit(200)
                ->get(),
        );
    }

    /**
     * Créer une campagne (brouillon).
     */
    public function store(StoreCampaignRequest $request): JsonResponse
    {
        $campaign = $this->manager->create($this->actor($request), $request->values(), $request->teamIds());

        return (new CampaignResource($campaign->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /**
     * Une campagne (404 hors périmètre).
     */
    public function show(Campaign $campaign): CampaignResource
    {
        Gate::authorize('view', $campaign);

        return new CampaignResource($campaign->load(self::RELATIONS));
    }

    /**
     * Modifier les réglages (`version` obligatoire, 412 si périmée ; questionnaire figé après lancement).
     */
    public function update(UpdateCampaignRequest $request, Campaign $campaign): CampaignResource
    {
        $updated = $this->manager->update($this->actor($request), $campaign, $request->values(), $request->teamIds(), $request->integer('version'));

        return new CampaignResource($updated->load(self::RELATIONS));
    }

    /**
     * Lancer, mettre en pause, reprendre, terminer ou archiver.
     */
    public function transition(Request $request, Campaign $campaign): CampaignResource
    {
        Gate::authorize('manage', Campaign::class);
        $validated = $request->validate([
            'transition' => ['required', 'string', Rule::enum(CampaignTransition::class)],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $updated = $this->manager->transition(
            $this->actor($request),
            $campaign,
            CampaignTransition::from((string) $validated['transition']),
            (int) $validated['version'],
        );

        return new CampaignResource($updated->load(self::RELATIONS));
    }

    /**
     * Supprimer un brouillon (409 pour une campagne lancée).
     */
    public function destroy(Request $request, Campaign $campaign): Response
    {
        Gate::authorize('manage', Campaign::class);
        $this->manager->delete($this->actor($request), $campaign);

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
