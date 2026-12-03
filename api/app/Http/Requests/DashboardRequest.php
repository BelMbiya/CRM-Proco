<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres du tableau de bord : période (AAAA-MM-JJ) et périmètre facultatif (équipe, catégorie).
 */
class DashboardRequest extends FormRequest
{
    private const ULID = 'regex:/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/';

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Ticket::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'team' => ['sometimes', 'nullable', 'string', self::ULID],
            'category' => ['sometimes', 'nullable', 'string', self::ULID],
        ];
    }
}
