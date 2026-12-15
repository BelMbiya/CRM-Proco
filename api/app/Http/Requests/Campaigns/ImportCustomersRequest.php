<?php

namespace App\Http\Requests\Campaigns;

use App\Http\Requests\Campaigns\Concerns\ValidatesAssignment;
use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Ajouter des clients du CRM à une campagne (US-B4). 🛡️ Filtres en liste blanche : toute autre clé
 * est refusée ; valeurs typées (code langue, ULID, dates).
 */
class ImportCustomersRequest extends FormRequest
{
    use ValidatesAssignment;

    public const FILTERS = ['language', 'ticket_category', 'ticket_open', 'ticket_from', 'ticket_to', 'created_from', 'created_to'];

    public function authorize(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'filters' => ['present', 'array:'.implode(',', self::FILTERS)],
            'filters.language' => ['sometimes', 'string', 'regex:/^[a-z]{2,3}$/'],
            'filters.ticket_category' => ['sometimes', 'string', 'ulid'],
            'filters.ticket_open' => ['sometimes', 'boolean'],
            'filters.ticket_from' => ['sometimes', 'date_format:Y-m-d'],
            'filters.ticket_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:filters.ticket_from'],
            'filters.created_from' => ['sometimes', 'date_format:Y-m-d'],
            'filters.created_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:filters.created_from'],
            ...$this->assignmentRules(),
        ];
    }

    /**
     * Filtres validés et typés.
     *
     * @return array{language?: string, ticket_category?: string, ticket_open?: bool, ticket_from?: string, ticket_to?: string, created_from?: string, created_to?: string}
     */
    public function filters(): array
    {
        /** @var array<string, mixed> $filters */
        $filters = $this->validated('filters', []);
        if (array_key_exists('ticket_open', $filters)) {
            $filters['ticket_open'] = filter_var($filters['ticket_open'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($filters['ticket_category'])) {
            $filters['ticket_category'] = strtolower((string) $filters['ticket_category']);
        }

        /** @var array{language?: string, ticket_category?: string, ticket_open?: bool, ticket_from?: string, ticket_to?: string, created_from?: string, created_to?: string} */
        return $filters;
    }
}
