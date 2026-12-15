<?php

namespace App\Http\Requests\Campaigns;

use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use App\Rules\EligibleCampaignAgent;
use App\Services\Campaigns\AgentBaseManager;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Répartir les numéros non attribués (US-B2) : agents éligibles et/ou équipes de la campagne
 * (chaque équipe vaut ses membres éligibles au moment de la répartition), mode connu.
 * `dry_run` : aperçu sans effet.
 */
class DistributeContactsRequest extends FormRequest
{
    public const MAX_AGENTS = 1000;

    public const MAX_TEAMS = 100;

    /** @var Collection<int, User>|null Destinataires résolus une fois (validation puis service). */
    private ?Collection $recipients = null;

    public function authorize(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'agents' => ['required_without:teams', 'array', 'max:'.self::MAX_AGENTS],
            'agents.*' => ['bail', 'required', 'string', 'ulid', 'distinct:ignore_case', new EligibleCampaignAgent($this->campaign())],
            'teams' => ['required_without:agents', 'array', 'max:'.self::MAX_TEAMS],
            'teams.*' => ['bail', 'required', 'string', 'ulid', 'distinct:ignore_case', $this->campaignTeam()],
            'mode' => ['required', Rule::in([AgentBaseManager::MODE_EQUAL, AgentBaseManager::MODE_BALANCE])],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }

    public function campaign(): Campaign
    {
        /** @var Campaign */
        return $this->route('campaign');
    }

    /**
     * Une équipe sans membre éligible est refusée : sinon rien ne serait attribué, en silence.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->input('teams', []) !== [] && $this->agents()->isEmpty()) {
                $validator->errors()->add('teams', "Aucun agent éligible dans ces équipes : actifs, avec le droit d'appeler.");
            }
        }];
    }

    /**
     * Destinataires : agents cités dans l'ordre choisi (il décide qui reçoit le reste d'une
     * division), puis membres éligibles des équipes par nom, chacun une seule fois. Deux requêtes,
     * quel que soit le nombre d'agents.
     *
     * @return Collection<int, User>
     */
    public function agents(): Collection
    {
        if ($this->recipients !== null) {
            return $this->recipients;
        }

        /** @var list<string> $ulids */
        $ulids = array_map('strtolower', (array) $this->input('agents', []));
        /** @var list<string> $teams */
        $teams = array_map('strtolower', (array) $this->input('teams', []));
        $order = array_flip($ulids);

        $named = $ulids === [] ? new Collection : User::query()->whereIn('ulid', $ulids)->get()
            ->sortBy(fn (User $user) => $order[$user->ulid])
            ->values();
        $members = $teams === [] ? new Collection : app(AgentBaseManager::class)->eligible($this->campaign())
            ->whereIn('team_id', Team::query()->select('id')->whereIn('ulid', $teams))
            ->orderBy('name')->orderBy('id')
            ->get();

        return $this->recipients = $named->concat($members)->unique('id')->values();
    }

    /** Équipe affectée à cette campagne (sinon 422, sans révéler les autres équipes). */
    private function campaignTeam(): Closure
    {
        $allowed = null;

        return function (string $attribute, mixed $value, Closure $fail) use (&$allowed): void {
            $allowed ??= $this->campaign()->teams()->pluck('teams.ulid')->map(fn (string $ulid) => strtolower($ulid))->all();
            if (! is_string($value) || ! in_array(strtolower($value), $allowed, true)) {
                $fail("Cette équipe n'est pas affectée à la campagne.");
            }
        };
    }

    public function mode(): string
    {
        return (string) $this->validated('mode');
    }

    public function dryRun(): bool
    {
        return $this->boolean('dry_run');
    }
}
