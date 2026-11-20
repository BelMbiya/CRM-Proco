<?php

namespace App\Http\Requests\Administration;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Liste COMPLÈTE des membres d'une équipe (remplacement). Un utilisateur listé quitte son
 * ancienne équipe ; un membre absent de la liste n'appartient plus à aucune équipe.
 */
class SyncTeamMembersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', Team::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['present', 'array', 'list', 'max:500'],
            'user_ids.*' => ['required', 'string', 'size:26', 'distinct', Rule::exists(User::class, 'ulid')->where('is_active', true)],
        ];
    }

    /**
     * 🛡️ Hiérarchie : on n'ajoute ni ne retire d'une équipe un compte de rang supérieur au sien
     * (un superviseur ne déplace pas un administrateur). Même règle que l'attribution des rôles.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $team = $this->route('team');
            $actor = $this->user();
            if ($validator->errors()->isNotEmpty() || ! $team instanceof Team || ! $actor instanceof User) {
                return;
            }

            $requested = $this->userIds();
            $current = User::query()->where('team_id', $team->id)->pluck('ulid')->all();
            $changed = [...array_diff($requested, $current), ...array_diff($current, $requested)];

            $outranking = User::query()->whereIn('ulid', $changed)->get()
                ->contains(fn (User $user) => $user->highestRoleRank() > $actor->highestRoleRank());

            if ($outranking) {
                $validator->errors()->add('user_ids', 'Vous ne pouvez pas déplacer un compte de rang supérieur au vôtre.');
            }
        }];
    }

    /**
     * @return list<string>
     */
    public function userIds(): array
    {
        /** @var list<string> $ids */
        $ids = $this->input('user_ids', []);

        return array_map('strtolower', $ids);
    }

    protected function prepareForValidation(): void
    {
        $ids = $this->input('user_ids');

        if (is_array($ids)) {
            $this->merge(['user_ids' => array_map(fn ($id) => is_string($id) ? strtolower($id) : $id, $ids)]);
        }
    }
}
