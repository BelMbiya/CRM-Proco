<?php

namespace App\Rules;

use App\Models\TicketCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Catégorie existante, active, dont le parent éventuel est lui aussi actif.
 */
final class ActiveCategory implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $category = is_string($value)
            ? TicketCategory::query()->with('parent')->where('ulid', strtolower($value))->first()
            : null;

        if ($category === null || ! $category->is_active || ($category->parent !== null && ! $category->parent->is_active)) {
            $fail('validation.exists')->translate();
        }
    }
}
