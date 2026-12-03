<?php

namespace App\Actions\Customers;

use App\Data\Customers\CustomerData;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Customers\CustomerPhoneBook;
use Illuminate\Support\Facades\DB;

/**
 * Crée une fiche client et ses numéros dans une seule transaction (tout ou rien), avec audit.
 */
class CreateCustomer
{
    public function __construct(
        private readonly CustomerPhoneBook $phoneBook,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, CustomerData $data): Customer
    {
        $phones = $data->phones ?? [];

        return $this->phoneBook->guard(null, $phones, fn () => DB::transaction(function () use ($actor, $data, $phones): Customer {
            $customer = new Customer($data->attributes);
            $customer->created_by = $actor->id;
            $customer->save();

            $this->phoneBook->sync($customer, $phones);

            $this->audit->record('customer.created', target: $customer, actor: $actor);

            return $customer->load('phones');
        }));
    }
}
