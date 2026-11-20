<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Données de démonstration de la phase 1 (développement local uniquement) : catégories génériques,
 * deux équipes, rattachement des comptes de démonstration et quelques clients.
 * Idempotent. À lancer après DemoUsersSeeder.
 *
 * Usage : php artisan db:seed --class=DemoCrmDataSeeder
 */
class DemoCrmDataSeeder extends Seeder
{
    private const CUSTOMERS = [
        ['name' => 'Mamie Kabongo', 'email' => 'mamie.kabongo@example.com', 'phones' => ['+243812345678']],
        ['name' => 'Patrick Ilunga', 'email' => null, 'phones' => ['+243991234567', '+243851234567']],
        ['name' => 'Chantal Mbuyi', 'email' => 'chantal.mbuyi@example.com', 'phones' => ['+243821112233']],
        ['name' => 'Joseph Kasongo', 'email' => null, 'phones' => ['+243978889900']],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        $this->call(TicketCategorySeeder::class);

        $service = Team::query()->firstOrCreate(['name' => 'Service client']);
        Team::query()->firstOrCreate(['name' => 'Facturation']);

        $supervisor = User::query()->where('username', 'superviseur.demo')->first();
        $service->forceFill(['supervisor_id' => $supervisor?->id])->save();

        User::query()
            ->whereIn('username', ['superviseur.demo', 'agent.demo'])
            ->update(['team_id' => $service->id]);

        foreach (self::CUSTOMERS as $definition) {
            if (CustomerPhone::query()->where('phone', $definition['phones'][0])->exists()) {
                continue;
            }

            $customer = Customer::query()->create(['name' => $definition['name'], 'email' => $definition['email']]);

            foreach ($definition['phones'] as $index => $phone) {
                CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => $phone, 'is_primary' => $index === 0]);
            }
        }

        $this->command?->info('Données de démonstration CRM prêtes (catégories, équipes, clients).');
    }
}
