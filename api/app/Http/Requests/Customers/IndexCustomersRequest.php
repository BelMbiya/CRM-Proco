<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;
use App\Queries\Customers\CustomerIndexQuery;
use Illuminate\Foundation\Http\FormRequest;

class IndexCustomersRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Customer::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            // Valeurs contrôlées en liste blanche (400) par CustomerIndexQuery.
            'filter' => ['sometimes', 'array'],
            'filter.search' => ['sometimes', 'string', 'max:160'],
        ];
    }

    public function toQuery(): CustomerIndexQuery
    {
        /** @var array<string, mixed> $filters */
        $filters = (array) $this->query('filter', []);

        return new CustomerIndexQuery($filters);
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
