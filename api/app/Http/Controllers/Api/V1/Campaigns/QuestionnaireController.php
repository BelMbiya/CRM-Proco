<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\SaveQuestionnaireDraftRequest;
use App\Http\Requests\Campaigns\StoreQuestionnaireRequest;
use App\Http\Requests\Campaigns\UpdateQuestionnaireRequest;
use App\Http\Resources\Campaigns\QuestionnaireResource;
use App\Http\Resources\Campaigns\QuestionnaireVersionResource;
use App\Models\Questionnaire;
use App\Models\User;
use App\Services\Campaigns\QuestionnaireManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Questionnaires d'appel versionnés (US-3.2) — réservé à `campaigns.manage`.
 */
class QuestionnaireController extends Controller
{
    public function __construct(private readonly QuestionnaireManager $manager) {}

    /**
     * Questionnaires (actifs d'abord, puis archivés), avec brouillon et dernière version publiée.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('manage', Questionnaire::class);

        return QuestionnaireResource::collection(
            Questionnaire::query()->with(['draft', 'published'])
                ->orderByRaw('archived_at IS NOT NULL')->orderBy('name')
                ->get(),
        );
    }

    /**
     * Créer un questionnaire : un brouillon v1 est préparé (question de consentement).
     */
    public function store(StoreQuestionnaireRequest $request): JsonResponse
    {
        $changes = $request->changes();
        $questionnaire = $this->manager->create($this->actor($request), (string) ($changes['name'] ?? ''), $changes['description'] ?? null);

        return $this->present($questionnaire)->response()->setStatusCode(201);
    }

    /**
     * Un questionnaire, son brouillon et sa dernière version publiée.
     */
    public function show(Questionnaire $questionnaire): QuestionnaireResource
    {
        Gate::authorize('manage', Questionnaire::class);

        return $this->present($questionnaire);
    }

    /**
     * Renommer, décrire, archiver ou désarchiver.
     */
    public function update(UpdateQuestionnaireRequest $request, Questionnaire $questionnaire): QuestionnaireResource
    {
        return $this->present($this->manager->update($this->actor($request), $questionnaire, $request->changes()));
    }

    /**
     * Enregistrer le brouillon (412 si `lock_version` est périmé).
     */
    public function saveDraft(SaveQuestionnaireDraftRequest $request, Questionnaire $questionnaire): QuestionnaireResource
    {
        return $this->present($this->manager->saveDraft($this->actor($request), $questionnaire, $request->definition(), $request->lockVersion()));
    }

    /**
     * Publier le brouillon : la version devient figée et utilisable par les campagnes.
     */
    public function publish(Request $request, Questionnaire $questionnaire): QuestionnaireResource
    {
        Gate::authorize('manage', Questionnaire::class);
        $validated = $request->validate(['lock_version' => ['required', 'integer', 'min:1']]);

        return $this->present($this->manager->publish($this->actor($request), $questionnaire, (int) $validated['lock_version']));
    }

    /**
     * Ouvrir un nouveau brouillon, copie de la dernière version publiée (409 s'il en existe un).
     */
    public function newDraft(Request $request, Questionnaire $questionnaire): JsonResponse
    {
        Gate::authorize('manage', Questionnaire::class);

        return $this->present($this->manager->newDraft($this->actor($request), $questionnaire))->response()->setStatusCode(201);
    }

    /**
     * Abandonner le brouillon et revenir à la dernière version publiée.
     */
    public function discardDraft(Request $request, Questionnaire $questionnaire): QuestionnaireResource
    {
        Gate::authorize('manage', Questionnaire::class);

        return $this->present($this->manager->discardDraft($this->actor($request), $questionnaire));
    }

    /**
     * Une version précise (numéro), brouillon ou publiée.
     */
    public function version(Questionnaire $questionnaire, int $number): QuestionnaireVersionResource
    {
        Gate::authorize('manage', Questionnaire::class);

        return new QuestionnaireVersionResource(
            $questionnaire->versions()->with('publisher')->where('number', $number)->firstOrFail(),
        );
    }

    private function present(Questionnaire $questionnaire): QuestionnaireResource
    {
        return new QuestionnaireResource($questionnaire->fresh(['draft', 'published.publisher']) ?? $questionnaire);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
