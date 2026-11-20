<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;

class UpdateCustomerRequest extends CustomerRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && ($this->user()?->can('update', $customer) ?? false);
    }

    protected function presence(): string
    {
        return 'sometimes';
    }
}
