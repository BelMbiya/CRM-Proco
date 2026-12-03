<?php

namespace App\Http\Requests\Administration;

use App\Models\TicketCategory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Socle des requêtes d'administration des catégories : autorisation et unicité du nom
 * parmi les catégories sœurs (insensible à la casse, comme l'index unique en base).
 */
abstract class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', TicketCategory::class);
    }

    /**
     * @param  callable(): (int|null)  $parentId  parent des sœurs à comparer
     */
    protected function uniqueAmongSiblings(callable $parentId, ?TicketCategory $except = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($parentId, $except): void {
            if (! is_string($value)) {
                return;
            }

            $taken = TicketCategory::query()
                ->when($parentId(), fn ($q, $id) => $q->where('parent_id', $id), fn ($q) => $q->whereNull('parent_id'))
                ->whereRaw('lower(name) = lower(?)', [trim($value)])
                ->when($except !== null, fn ($q) => $q->whereKeyNot($except?->getKey()))
                ->exists();

            if ($taken) {
                $fail('Une catégorie porte déjà ce nom à ce niveau.');
            }
        };
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }
}
