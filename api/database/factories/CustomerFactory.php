<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerPhone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->optional()->safeEmail(),
            'notes' => null,
        ];
    }

    /**
     * Numéro principal (E.164). Sans argument : numéro RDC unique généré.
     */
    public function withPhone(?string $e164 = null): static
    {
        return $this->afterCreating(function (Customer $customer) use ($e164): void {
            CustomerPhone::query()->create([
                'customer_id' => $customer->id,
                'phone' => $e164 ?? '+24381'.fake()->unique()->numerify('#######'),
                'is_primary' => true,
            ]);
        });
    }
}
