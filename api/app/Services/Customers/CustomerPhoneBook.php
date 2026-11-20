<?php

namespace App\Services\Customers;

use App\Domain\Shared\PhoneNumber;
use App\Exceptions\Http\ProblemException;
use App\Models\Customer;
use App\Models\CustomerPhone;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Annuaire téléphonique des clients : un numéro appartient à une seule fiche.
 *
 * Deux barrières :
 *  1. vérification préalable → 409 lisible avec la fiche existante ;
 *  2. index unique PostgreSQL → si deux agents créent la même fiche au même instant,
 *     le second insert échoue et reçoit le même 409 (aucun doublon possible).
 */
class CustomerPhoneBook
{
    public function find(PhoneNumber $phone): ?Customer
    {
        return CustomerPhone::query()->where('phone', $phone->e164)->first()?->customer;
    }

    /**
     * Remplace les numéros d'une fiche (le premier devient principal). À appeler dans une transaction.
     *
     * @param  list<PhoneNumber>  $phones
     *
     * @throws ProblemException 409 si un numéro appartient à une autre fiche
     */
    public function sync(Customer $customer, array $phones): void
    {
        $this->ensureAvailable($customer, $phones);

        $customer->phones()->getQuery()->delete();

        foreach ($phones as $index => $phone) {
            CustomerPhone::query()->create([
                'customer_id' => $customer->id,
                'phone' => $phone->e164,
                'is_primary' => $index === 0,
            ]);
        }

        $customer->unsetRelation('phones');
    }

    /**
     * Exécute une écriture transactionnelle ; si elle perd la course contre une écriture
     * concurrente du même numéro (violation d'unicité), la transaction est déjà annulée :
     * on désigne alors la fiche gagnante (409) au lieu d'une erreur 500.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @param  list<PhoneNumber>  $phones
     * @return T
     */
    public function guard(?Customer $customer, array $phones, callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $e) {
            $this->ensureAvailable($customer, $phones);

            throw $e;
        }
    }

    /**
     * @param  list<PhoneNumber>  $phones
     */
    private function ensureAvailable(?Customer $customer, array $phones): void
    {
        $owner = CustomerPhone::query()
            ->whereIn('phone', array_map(fn (PhoneNumber $phone) => $phone->e164, $phones))
            ->when($customer?->exists, fn ($query) => $query->where('customer_id', '!=', $customer?->id))
            ->with('customer')
            ->first()?->customer;

        if ($owner !== null) {
            throw new ProblemException(
                409,
                'customer-phone-taken',
                'Numéro déjà attribué.',
                'Ce numéro appartient déjà à une autre fiche client.',
                ['existing_customer_id' => $owner->ulid],
            );
        }
    }
}
