<?php

namespace App\Queries\Tickets;

use App\Domain\Shared\Exceptions\InvalidPhoneNumber;
use App\Domain\Shared\PhoneNumber;
use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStatus;
use App\Exceptions\Http\ProblemException;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\PhoneNumberRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Builder de la file de tickets (écran ET export Excel : mêmes filtres, mêmes résultats).
 *
 *  - visibilité appliquée EN PREMIER et toujours (TicketVisibility) : aucun filtre ne l'élargit ;
 *  - filtres en liste blanche, valeurs validées (400 sinon) ;
 *  - tri sur `id` (monotone avec la date de création) : pagination par curseur stable,
 *    servie par les index composites (team_id|assignee_id|status, …, id).
 */
final class TicketIndexQuery
{
    private const FILTERS = ['status', 'priority', 'category', 'team', 'assignee', 'customer', 'search', 'created_from', 'created_to'];

    /** Tri exposé => sens sur `id`. */
    private const SORTS = ['-created_at' => 'desc', 'created_at' => 'asc'];

    private const ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/i';

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        private readonly User $user,
        private readonly array $filters = [],
        private readonly ?string $sort = null,
    ) {}

    /**
     * @return Builder<Ticket>
     */
    public function build(): Builder
    {
        $query = TicketVisibility::apply(Ticket::query(), $this->user)
            ->with(['customer.primaryPhone', 'category.parent', 'team', 'assignee', 'creator']);

        foreach ($this->filters as $name => $value) {
            if (! in_array($name, self::FILTERS, true)) {
                throw ProblemException::invalidQueryParameter("Filtre inconnu : {$name}.");
            }

            if (! is_string($value)) {
                throw ProblemException::invalidQueryParameter("Valeur invalide pour le filtre {$name}.");
            }

            $value = trim($value);

            if ($value === '') {
                continue;
            }

            match ($name) {
                'status' => $this->status($query, $value),
                'priority' => $query->whereIn('tickets.priority', $this->enumValues(TicketPriority::class, $value, $name)),
                'category' => $this->category($query, $this->ulid($value, $name)),
                'team' => $query->whereIn('tickets.team_id', fn (QueryBuilder $q) => $q->select('id')->from('teams')->where('ulid', $this->ulid($value, $name))),
                'assignee' => $this->assignee($query, $value),
                'customer' => $query->whereIn('tickets.customer_id', fn (QueryBuilder $q) => $q->select('id')->from('customers')->where('ulid', $this->ulid($value, $name))),
                'search' => $this->search($query, $value),
                'created_from' => $query->where('tickets.created_at', '>=', $this->date($value, $name)->startOfDay()),
                'created_to' => $query->where('tickets.created_at', '<', $this->date($value, $name)->addDay()->startOfDay()),
            };
        }

        $direction = self::SORTS[$this->sort ?? '-created_at']
            ?? throw ProblemException::invalidQueryParameter("Tri inconnu : {$this->sort}.");

        return $query->orderBy('tickets.id', $direction);
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    private function status(Builder $query, string $value): void
    {
        $statuses = $value === 'open'
            ? array_map(fn (TicketStatus $status) => $status->value, TicketStatus::open())
            : $this->enumValues(TicketStatus::class, $value, 'status');

        $query->whereIn('tickets.status', $statuses);
    }

    /**
     * Une catégorie inclut ses sous-catégories (arbre à deux niveaux).
     *
     * @param  Builder<Ticket>  $query
     */
    private function category(Builder $query, string $ulid): void
    {
        $query->whereIn('tickets.category_id', fn (QueryBuilder $q) => $q->select('c.id')
            ->from('ticket_categories as c')
            ->leftJoin('ticket_categories as p', 'p.id', '=', 'c.parent_id')
            ->where('c.ulid', $ulid)
            ->orWhere('p.ulid', $ulid));
    }

    /**
     * `me`, `none` ou l'ULID d'un utilisateur.
     *
     * @param  Builder<Ticket>  $query
     */
    private function assignee(Builder $query, string $value): void
    {
        match ($value) {
            'me' => $query->where('tickets.assignee_id', $this->user->id),
            'none' => $query->whereNull('tickets.assignee_id'),
            default => $query->whereIn('tickets.assignee_id', fn (QueryBuilder $q) => $q->select('id')->from('users')->where('ulid', $this->ulid($value, 'assignee'))),
        };
    }

    /**
     * Référence exacte, numéro du client (tout format) ou texte de l'objet (index trigramme).
     *
     * @param  Builder<Ticket>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $phone = $this->asPhone($term);
        $pattern = '%'.addcslashes($term, '\\%_').'%';

        $query->where(function (Builder $where) use ($term, $phone, $pattern): void {
            $where->where('tickets.reference', mb_strtoupper($term));

            if ($phone !== null) {
                $where->orWhereIn('tickets.customer_id', fn (QueryBuilder $q) => $q->select('customer_id')->from('customer_phones')->where('phone', $phone->e164));
            } else {
                $where->orWhereRaw("tickets.subject ILIKE ? ESCAPE '\\'", [$pattern]);
            }
        });
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return list<string>
     */
    private function enumValues(string $enum, string $csv, string $filter): array
    {
        $values = array_values(array_unique(array_filter(array_map('trim', explode(',', $csv)))));

        foreach ($values as $value) {
            if ($enum::tryFrom($value) === null) {
                throw ProblemException::invalidQueryParameter("Valeur inconnue pour le filtre {$filter} : {$value}.");
            }
        }

        return $values;
    }

    private function ulid(string $value, string $filter): string
    {
        if (preg_match(self::ULID, $value) !== 1) {
            throw ProblemException::invalidQueryParameter("Identifiant invalide pour le filtre {$filter}.");
        }

        return strtolower($value); // HasUlids stocke les ULID en minuscules
    }

    private function date(string $value, string $filter): CarbonImmutable
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC')
            : null;

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw ProblemException::invalidQueryParameter("Date invalide pour le filtre {$filter} (format AAAA-MM-JJ).");
        }

        return $date;
    }

    private function asPhone(string $term): ?PhoneNumber
    {
        if (strlen((string) preg_replace('/\D/', '', $term)) < 6) {
            return null;
        }

        try {
            return PhoneNumber::parse($term, PhoneNumberRule::region());
        } catch (InvalidPhoneNumber) {
            return null;
        }
    }
}
