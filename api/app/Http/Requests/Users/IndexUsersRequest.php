<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Queries\Users\UserIndexQuery;
use Illuminate\Foundation\Http\FormRequest;

class IndexUsersRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            // Sous-clés déclarées pour la documentation OpenAPI ; leurs valeurs sont contrôlées
            // (liste blanche, 400) par UserIndexQuery.
            'filter' => ['sometimes', 'array'],
            'filter.search' => ['sometimes', 'string'],
            'filter.role' => ['sometimes', 'string'],
            'filter.status' => ['sometimes', 'string'],
            'sort' => ['sometimes', 'string', 'max:30'],
        ];
    }

    public function toQuery(): UserIndexQuery
    {
        /** @var array<string, mixed> $filters */
        $filters = (array) $this->query('filter', []);

        return new UserIndexQuery($filters, $this->filled('sort') ? $this->string('sort')->toString() : null);
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
