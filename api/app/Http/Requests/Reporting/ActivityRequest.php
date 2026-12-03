<?php

namespace App\Http\Requests\Reporting;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres de l'activité : période (AAAA-MM-JJ), agent (détail) ou équipe (liste), en ULID.
 */
class ActivityRequest extends FormRequest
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
            'agent' => ['sometimes', 'string', self::ULID],
            'team' => ['sometimes', 'string', self::ULID],
        ];
    }
}
