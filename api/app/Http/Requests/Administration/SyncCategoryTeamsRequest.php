<?php

namespace App\Http\Requests\Administration;

use App\Models\Team;
use App\Models\TicketCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Liste COMPLÈTE des équipes d'une catégorie (vide = catégorie ouverte à toutes les équipes).
 */
class SyncCategoryTeamsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', TicketCategory::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'team_ids' => ['present', 'array', 'list', 'max:200'],
            'team_ids.*' => ['required', 'string', 'size:26', 'distinct', Rule::exists(Team::class, 'ulid')],
        ];
    }

    /**
     * @return list<string>
     */
    public function teamIds(): array
    {
        /** @var list<string> $ids */
        $ids = $this->input('team_ids', []);

        return $ids;
    }

    protected function prepareForValidation(): void
    {
        $ids = $this->input('team_ids');

        if (is_array($ids)) {
            $this->merge(['team_ids' => array_map(fn ($id) => is_string($id) ? strtolower($id) : $id, $ids)]);
        }
    }
}
