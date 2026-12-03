<?php

namespace App\Http\Requests\Administration;

use App\Models\Team;
use App\Models\TicketCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Liste COMPLÈTE des catégories (et sous-catégories) proposées à une équipe.
 */
class SyncTeamCategoriesRequest extends FormRequest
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
            'category_ids' => ['present', 'array', 'list', 'max:500'],
            'category_ids.*' => ['required', 'string', 'size:26', 'distinct', Rule::exists(TicketCategory::class, 'ulid')],
        ];
    }

    /**
     * @return list<string>
     */
    public function categoryIds(): array
    {
        /** @var list<string> $ids */
        $ids = $this->input('category_ids', []);

        return $ids;
    }

    protected function prepareForValidation(): void
    {
        $ids = $this->input('category_ids');

        if (is_array($ids)) {
            $this->merge(['category_ids' => array_map(fn ($id) => is_string($id) ? strtolower($id) : $id, $ids)]);
        }
    }
}
