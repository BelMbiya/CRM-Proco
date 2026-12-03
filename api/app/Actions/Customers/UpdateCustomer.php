<?php

namespace App\Actions\Customers;

use App\Data\Customers\CustomerData;
use App\Domain\Shared\PhoneNumber;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Customers\CustomerPhoneBook;
use Illuminate\Support\Facades\DB;

/**
 * Modifie une fiche client sous verrou de ligne (deux agents sur la même fiche sont sérialisés),
 * avec audit avant/après des seuls champs réellement modifiés.
 */
class UpdateCustomer
{
    public function __construct(
        private readonly CustomerPhoneBook $phoneBook,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Customer $customer, CustomerData $data): Customer
    {
        return $this->phoneBook->guard($customer, $data->phones ?? [], fn () => DB::transaction(function () use ($actor, $customer, $data): Customer {
            /** @var Customer $locked */
            $locked = Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            $before = [];
            $after = [];

            foreach ($data->attributes as $field => $value) {
                $locked->setAttribute($field, $value);

                if ($locked->isDirty($field)) {
                    $before[$field] = $locked->getOriginal($field);
                    $after[$field] = $locked->getAttribute($field);
                }
            }

            if (array_key_exists('name', $after)) {
                $locked->name_pending = false; // Le vrai nom vient d'être donné.
            }

            $locked->save();

            if ($data->phones !== null) {
                $current = $locked->phones()->pluck('phone')->all();
                $next = array_map(fn (PhoneNumber $phone) => $phone->e164, $data->phones);

                if ($current !== $next) {
                    $this->phoneBook->sync($locked, $data->phones);
                    $before['phones'] = $current;
                    $after['phones'] = $next;
                }
            }

            if ($after !== []) {
                $locked->touch();
                $this->audit->record('customer.updated', target: $locked, changes: ['before' => $before, 'after' => $after], actor: $actor);
            }

            return $locked->load('phones');
        }, attempts: 3));
    }
}
