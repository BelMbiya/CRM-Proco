<?php

namespace App\Http\Requests\Administration;

use App\Models\TicketCategory;

class UpdateCategoryRequest extends CategoryRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->category();

        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80', $this->uniqueAmongSiblings(fn () => $category->parent_id, $category)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function category(): TicketCategory
    {
        /** @var TicketCategory */
        return $this->route('category');
    }

    /**
     * @return array{name?: string, is_active?: bool}
     */
    public function changes(): array
    {
        /** @var array{name?: string, is_active?: bool} */
        return array_intersect_key($this->validated(), array_flip(['name', 'is_active']));
    }
}
