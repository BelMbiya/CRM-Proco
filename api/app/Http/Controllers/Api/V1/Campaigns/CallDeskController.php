<?php

namespace App\Http\Controllers\Api\V1\Campaigns;

use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\DialNumberRequest;
use App\Http\Requests\Campaigns\RecordCallOutcomeRequest;
use App\Http\Resources\Campaigns\CallSessionResource;
use App\Http\Resources\Campaigns\CampaignContactResource;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\User;
use App\Services\Campaigns\AgentBaseManager;
use App\Services\Campaigns\CallDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Poste d'appel de l'agent (US-3.5).
 */
class CallDeskController extends Controller
{
    public function __construct(private readonly CallDesk $desk, private readonly AgentBaseManager $bases) {}

    /**
     * Appel suivant : reprend l'appel en cours de l'agent, sinon réserve le prochain numéro de SA
     * base (ses rappels échus d'abord). `data` vaut null quand rien n'est à appeler ; `meta.reason` :
     * `nothing_due` (relances à venir, `meta.next_due_at`), `base_finished` (base traitée),
     * `no_base` (aucun numéro attribué). `meta.base` : compteurs de la base.
     *
     * @response array{data: array{contact: array{id: string, phone: string, phone_display: string, name: string|null, attempt: int, max_attempts: int, is_callback: bool, last_outcome: string|null, reserved_until: string|null}, customer: array{id: string, name: string, name_pending: bool, preferred_language: string|null, tickets: list<array{id: string, reference: string, subject: string, status: array{value: string, label: string}, created_at: string}>}|null, questionnaire: array{version_id: string, definition: array{intro: string|null, closing: string|null, questions: list<array{key: string, type: 'single_choice'|'multiple_choice'|'short_text'|'long_text'|'number'|'date'|'nps', label: string, help: string|null, required: bool, options: list<array{key: string, label: string, action: 'end_call'|'callback'|'create_ticket'|'out_of_target'|null, profile_value?: string|null}>, min: float|null, max: float|null, visible_if: array{question: string, equals: list<string>}|null, profile_field?: 'preferred_language'|null}>}}|null, variables: array{client: array{nom: string|null, telephone: string, langue: string|null}, agent: array{nom: string, prenom: string}, campagne: array{nom: string, periode: string|null}, commanditaire: string|null}}|null, meta?: array{reason: 'nothing_due'|'base_finished'|'no_base', next_due_at: string|null, base: array{total: int, to_call: int, callbacks: int, done: int}}}
     */
    public function next(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('call', $campaign);
        $agent = $this->agent($request);

        $contact = $this->desk->next($agent, $campaign);

        if ($contact === null) {
            $base = $this->bases->base($agent, $campaign);
            $reason = match (true) {
                $base['total'] === 0 => 'no_base',
                $base['to_call'] + $base['callbacks'] === 0 => 'base_finished',
                default => 'nothing_due',
            };

            return response()->json(['data' => null, 'meta' => [
                'reason' => $reason,
                'next_due_at' => $this->desk->nextDueAt($agent, $campaign)?->toIso8601String(),
                'base' => $base,
            ]]);
        }

        $campaign->loadMissing('questionnaireVersion');

        return (new CallSessionResource($contact->load('customer'), $campaign, $agent))->response();
    }

    /**
     * Saisir un numéro : hors liste ou donné par le client. Ajouté à la campagne au besoin et
     * ouvert pour l'agent (même réponse qu'« Appel suivant »).
     *
     * @response array{data: array{contact: array{id: string, phone: string, phone_display: string, name: string|null, attempt: int, max_attempts: int, is_callback: bool, last_outcome: string|null, reserved_until: string|null}, customer: array{id: string, name: string, name_pending: bool, preferred_language: string|null, tickets: list<array{id: string, reference: string, subject: string, status: array{value: string, label: string}, created_at: string}>}|null, questionnaire: array{version_id: string, definition: array{intro: string|null, closing: string|null, questions: list<array{key: string, type: 'single_choice'|'multiple_choice'|'short_text'|'long_text'|'number'|'date'|'nps', label: string, help: string|null, required: bool, options: list<array{key: string, label: string, action: 'end_call'|'callback'|'create_ticket'|'out_of_target'|null, profile_value?: string|null}>, min: float|null, max: float|null, visible_if: array{question: string, equals: list<string>}|null, profile_field?: 'preferred_language'|null}>}}|null, variables: array{client: array{nom: string|null, telephone: string, langue: string|null}, agent: array{nom: string, prenom: string}, campagne: array{nom: string, periode: string|null}, commanditaire: string|null}}}
     */
    public function dial(DialNumberRequest $request, Campaign $campaign): JsonResponse
    {
        $agent = $this->agent($request);
        $contact = $this->desk->dial($agent, $campaign, $request->phone(), $request->contactName());
        $campaign->loadMissing('questionnaireVersion');

        return (new CallSessionResource($contact->load('customer'), $campaign, $agent))->response();
    }

    /**
     * Conclure l'appel : issue, réponses, rappel éventuel, ticket créé pendant l'appel.
     */
    public function finish(RecordCallOutcomeRequest $request, Campaign $campaign, CampaignContact $contact): JsonResponse
    {
        $campaign->loadMissing('questionnaireVersion');

        $attempt = $this->desk->finish(
            $this->agent($request),
            $campaign,
            $contact,
            $request->outcome(),
            $request->answers(),
            $request->startedAt(),
            $request->callbackAt(),
            $request->string('notes')->toString() ?: null,
            $request->ticket(),
        );

        return response()->json(['data' => [
            'contact' => new CampaignContactResource($attempt->contact),
            'call' => ['id' => $attempt->ulid],
        ]], 201);
    }

    /**
     * Rendre le contact sans l'appeler (aucune tentative comptée).
     */
    public function release(Request $request, Campaign $campaign, CampaignContact $contact): Response
    {
        Gate::authorize('call', $campaign);
        $this->desk->release($this->agent($request), $contact);

        return response()->noContent();
    }

    /**
     * Compteurs de ma base sur cette campagne : à appeler, rappels, terminés.
     *
     * @response array{data: array{total: int, to_call: int, callbacks: int, done: int}}
     */
    public function base(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('call', $campaign);

        return response()->json(['data' => $this->bases->base($this->agent($request), $campaign)]);
    }

    /**
     * Mes rappels prévus sur cette campagne.
     */
    public function callbacks(Request $request, Campaign $campaign): AnonymousResourceCollection
    {
        Gate::authorize('call', $campaign);

        return CampaignContactResource::collection($this->desk->callbacks($this->agent($request), $campaign));
    }

    private function agent(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
