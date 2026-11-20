<?php

namespace App\Http\Requests\Administration;

use App\Models\TicketCategory;
use Closure;

class StoreCategoryRequest extends CategoryRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'parent_id' => ['sometimes', 'nullable', 'string', 'size:26', $this->rootCategory()],
            'name' => ['required', 'string', 'min:2', 'max:80', $this->uniqueAmongSiblings(fn () => $this->parent()?->id)],
        ];
    }

    public function parent(): ?TicketCategory
    {
        return $this->filled('parent_id')
            ? TicketCategory::query()->where('ulid', strtolower($this->string('parent_id')->toString()))->first()
            : null;
    }

    /**
     * Arbre à deux niveaux : le parent doit être une catégorie racine.
     */
    private function rootCategory(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $parent = $this->parent();

            if ($parent === null) {
                $fail('validation.exists')->translate();
            } elseif ($parent->parent_id !== null) {
                $fail('Une sous-catégorie ne peut pas avoir elle-même de sous-catégories (deux niveaux au plus).');
            }
        };
    }
}
