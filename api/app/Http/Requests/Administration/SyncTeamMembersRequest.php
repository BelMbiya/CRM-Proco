<?php

namespace App\Http\Requests\Administration;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
