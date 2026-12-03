<?php

namespace App\Http\Requests\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\TicketIndexQuery;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Demande d'export : mêmes filtres que la file (`filter[...]`, `sort`), transmis dans le corps.
 * Les valeurs sont contrôlées en liste blanche par TicketIndexQuery (400 si inconnues).
 */
class StoreTicketExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('export', Ticket::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['sometimes', 'string'],
            'filter.priority' => ['sometimes', 'string'],
            'filter.category' => ['sometimes', 'string'],
            'filter.team' => ['sometimes', 'string'],
            'filter.assignee' => ['sometimes', 'string'],
            'filter.customer' => ['sometimes', 'string'],
            'filter.search' => ['sometimes', 'string', 'max:200'],
            'filter.created_from' => ['sometimes', 'string'],
            'filter.created_to' => ['sometimes', 'string'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        /** @var array<string, mixed> */
        return (array) $this->input('filter', []);
    }

    public function sort(): ?string
    {
        return $this->filled('sort') ? $this->string('sort')->toString() : null;
    }

    public function toQuery(): TicketIndexQuery
    {
        /** @var User $user */
        $user = $this->user();

        return new TicketIndexQuery($user, $this->filters(), $this->sort());
    }
}
