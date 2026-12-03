<?php

namespace App\Http\Requests\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\TicketIndexQuery;
use Illuminate\Foundation\Http\FormRequest;

class IndexTicketsRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 50;

    public const MAX_PER_PAGE = 100;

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
            'cursor' => ['sometimes', 'string', 'max:512'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            // Valeurs contrôlées en liste blanche (400) par TicketIndexQuery.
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
            'sort' => ['sometimes', 'string', 'max:30'],
        ];
    }

    public function toQuery(): TicketIndexQuery
    {
        /** @var User $user */
        $user = $this->user();

        /** @var array<string, mixed> $filters */
        $filters = (array) $this->query('filter', []);

        return new TicketIndexQuery($user, $filters, $this->filled('sort') ? $this->string('sort')->toString() : null);
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
