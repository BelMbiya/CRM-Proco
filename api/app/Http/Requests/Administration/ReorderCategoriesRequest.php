<?php

namespace App\Http\Requests\Administration;

use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Validator;

/**
 * Nouvel ordre des catégories d'UN niveau : la liste doit contenir exactement toutes les sœurs
 * (ni catégorie d'un autre niveau, ni oubli) — sinon l'ordre résultant serait ambigu.
 */
class ReorderCategoriesRequest extends CategoryRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'parent_id' => ['present', 'nullable', 'string', 'size:26'],
            'ids' => ['required', 'array', 'list', 'max:500'],
            'ids.*' => ['required', 'string', 'size:26', 'distinct'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $siblings = $this->siblingQuery()->pluck('ulid')->sort()->values()->all();
            $given = collect($this->ids())->sort()->values()->all();

            if ($this->filled('parent_id') && $this->parentId() === null) {
                $validator->errors()->add('parent_id', __('validation.exists', ['attribute' => 'parent_id']));
            } elseif ($siblings !== $given) {
                $validator->errors()->add('ids', 'La liste doit contenir exactement toutes les catégories de ce niveau.');
            }
        }];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        /** @var list<string> $ids */
        $ids = $this->input('ids', []);

        return array_map('strtolower', $ids);
    }

    public function parentId(): ?int
    {
        if (! $this->filled('parent_id')) {
            return null;
        }

        return TicketCategory::query()->where('ulid', strtolower($this->string('parent_id')->toString()))->value('id');
    }

    /**
     * @return Builder<TicketCategory>
     */
    public function siblingQuery(): Builder
    {
        $parentId = $this->parentId();

        return TicketCategory::query()->when(
            $parentId,
            fn ($q) => $q->where('parent_id', $parentId),
            fn ($q) => $q->whereNull('parent_id'),
        );
    }
}
