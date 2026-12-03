<?php

namespace App\Queries\Customers;

use App\Domain\Shared\Exceptions\InvalidPhoneNumber;
use App\Domain\Shared\PhoneNumber;
use App\Exceptions\Http\ProblemException;
use App\Models\Customer;
use App\Rules\PhoneNumberRule;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder de la liste des clients (filtres en liste blanche, 400 sinon).
 *
 * Recherche « intelligente » : un terme qui est un numéro valide → égalité exacte sur
 * customer_phones.phone (index unique) ; sinon nom (index GIN trigram) ou e-mail.
 */
final class CustomerIndexQuery
{
    private const FILTERS = ['search'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(private readonly array $filters = []) {}

    /**
     * @return Builder<Customer>
     */
    public function build(): Builder
    {
        $query = Customer::query()->with('phones');

        foreach ($this->filters as $name => $value) {
            if (! in_array($name, self::FILTERS, true)) {
                throw ProblemException::invalidQueryParameter("Filtre inconnu : {$name}.");
            }

            if (! is_string($value)) {
                throw ProblemException::invalidQueryParameter("Valeur invalide pour le filtre {$name}.");
            }

            $this->search($query, $value);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @param  Builder<Customer>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $phone = $this->asPhone($term);

        if ($phone !== null) {
            $query->whereHas('phones', fn (Builder $phones) => $phones->where('phone', $phone->e164));

            return;
        }

        $pattern = '%'.addcslashes($term, '\\%_').'%';

        $query->where(fn (Builder $where) => $where
            ->whereRaw("name ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("email ILIKE ? ESCAPE '\\'", [$pattern]));
    }

    private function asPhone(string $term): ?PhoneNumber
    {
        if (preg_match('/\d{6,}/', preg_replace('/\D/', '', $term) ?? '') !== 1) {
            return null;
        }

        try {
            return PhoneNumber::parse($term, PhoneNumberRule::region());
        } catch (InvalidPhoneNumber) {
            return null;
        }
    }
}
