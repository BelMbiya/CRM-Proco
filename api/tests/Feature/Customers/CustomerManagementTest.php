<?php

/*
 * US-1.2 — Fiche client : identification par téléphone pendant l'appel, création sans doublon,
 * consultation et modification.
 */

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPhone;

function customerWithPhone(string $e164, array $attributes = []): Customer
{
    return Customer::factory()->withPhone($e164)->create($attributes);
}

// --- Recherche par téléphone pendant l'appel ----------------------------------

describe('identification par téléphone', function () {
    it('retrouve le client quel que soit le format saisi', function (string $typed) {
        signedInAdmin('agent');
        $customer = customerWithPhone('+243812345678', ['name' => 'Mamie Kabongo']);

        $this->postJson('/v1/customers/lookup', ['phone' => $typed])
            ->assertOk()
            ->assertJsonPath('data.id', $customer->ulid)
            ->assertJsonPath('data.name', 'Mamie Kabongo')
            ->assertJsonPath('data.phones.0.number', '+243812345678')
            ->assertJsonPath('data.phones.0.display', '+243 812 345 678');
    })->with(['0812345678', '081 234 56 78', '+243 81 234 5678', '00243812345678', '+243-81-234-5678']);

    it('retrouve un client par un numéro secondaire', function () {
        signedInAdmin('agent');
        $customer = customerWithPhone('+243812345678');
        CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => '+243991234567']);

        $this->postJson('/v1/customers/lookup', ['phone' => '0991234567'])
            ->assertOk()
            ->assertJsonPath('data.id', $customer->ulid);
    });

    it('répond data: null pour un numéro inconnu (nouveau client)', function () {
        signedInAdmin('agent');

        $this->postJson('/v1/customers/lookup', ['phone' => '0812345678'])
            ->assertOk()
            ->assertExactJson(['data' => null]);
    });

    it('refuse un numéro invalide', function (mixed $phone) {
        signedInAdmin('agent');

        $this->postJson('/v1/customers/lookup', ['phone' => $phone])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    })->with(['', '12', 'abc', '0812345678; DROP TABLE customers', [['0812345678']]]);
});

// --- Liste et recherche -------------------------------------------------------

describe('liste', function () {
    it('pagine les clients, plus récents d\'abord', function () {
        signedInAdmin('agent');
        Customer::factory()->count(3)->withPhone()->create();

        $this->getJson('/v1/customers')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'phones', 'created_at']], 'meta' => ['total']])
            ->assertJsonPath('meta.total', 3);
    });

    it('recherche par nom sans tenir compte de la casse', function () {
        signedInAdmin('agent');
        customerWithPhone('+243812345678', ['name' => 'Mamie Kabongo']);
        customerWithPhone('+243991234567', ['name' => 'Patrick Ilunga']);

        $this->getJson('/v1/customers?filter[search]=kabon')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Mamie Kabongo');
    });

    it('recherche par numéro de téléphone complet', function () {
        signedInAdmin('agent');
        customerWithPhone('+243812345678', ['name' => 'Mamie Kabongo']);
        customerWithPhone('+243991234567', ['name' => 'Patrick Ilunga']);

        $this->getJson('/v1/customers?filter[search]='.urlencode('099 123 4567'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Patrick Ilunga');
    });

    it('🛡️ traite les jokers SQL comme du texte', function () {
        signedInAdmin('agent');
        customerWithPhone('+243812345678');

        $this->getJson('/v1/customers?filter[search]='.urlencode('%'))->assertOk()->assertJsonPath('meta.total', 0);
    });

    it('🛡️ refuse un filtre inconnu', function () {
        signedInAdmin('agent');

        $this->getJson('/v1/customers?filter[created_by]=1')->assertStatus(400);
    });
});

// --- Création -----------------------------------------------------------------

describe('création', function () {
    it('crée un client avec ses numéros normalisés, le premier principal', function () {
        $agent = signedInAdmin('agent');

        $response = $this->postJson('/v1/customers', [
            'name' => '  Mamie Kabongo ',
            'email' => 'Mamie@Example.COM',
            'phones' => ['081 234 5678', '+243 99 123 4567'],
        ])->assertCreated();

        $response->assertJsonPath('data.name', 'Mamie Kabongo')
            ->assertJsonPath('data.email', 'mamie@example.com')
            ->assertJsonPath('data.phones.0.number', '+243812345678')
            ->assertJsonPath('data.phones.0.is_primary', true)
            ->assertJsonPath('data.phones.1.number', '+243991234567')
            ->assertJsonPath('data.phones.1.is_primary', false);

        $customer = Customer::query()->where('ulid', $response->json('data.id'))->firstOrFail();
        expect($customer->created_by)->toBe($agent->id);

        $audit = AuditLog::query()->where('action', 'customer.created')->sole();
        expect($audit->target_id)->toBe($customer->ulid)
            ->and($audit->actor_id)->toBe($agent->id);
    });

    it('refuse un numéro déjà attribué et désigne la fiche existante (409)', function () {
        signedInAdmin('agent');
        $existing = customerWithPhone('+243812345678');

        $this->postJson('/v1/customers', ['name' => 'Doublon', 'phones' => ['0812345678']])
            ->assertStatus(409)
            ->assertJsonPath('type', config('crm.problem_base_uri').'/customer-phone-taken')
            ->assertJsonPath('existing_customer_id', $existing->ulid);

        expect(Customer::query()->count())->toBe(1);
    });

    it('refuse deux fois le même numéro dans la même fiche', function () {
        signedInAdmin('agent');

        $this->postJson('/v1/customers', ['name' => 'Mamie', 'phones' => ['0812345678', '+243812345678']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phones.1');
    });

    it('valide les champs', function (array $payload, string $field) {
        signedInAdmin('agent');

        $this->postJson('/v1/customers', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'nom manquant' => [['phones' => ['0812345678']], 'name'],
        'nom trop long' => [['name' => str_repeat('a', 161), 'phones' => ['0812345678']], 'name'],
        'aucun numéro' => [['name' => 'Mamie', 'phones' => []], 'phones'],
        'numéro invalide' => [['name' => 'Mamie', 'phones' => ['12345']], 'phones.0'],
        'trop de numéros' => [['name' => 'Mamie', 'phones' => ['0812345671', '0812345672', '0812345673', '0812345674', '0812345675', '0812345676']], 'phones'],
        'e-mail invalide' => [['name' => 'Mamie', 'email' => 'pas-un-email', 'phones' => ['0812345678']], 'email'],
    ]);

    it('🛡️ ignore les champs non autorisés (mass assignment)', function () {
        signedInAdmin('agent');
        $other = userWithRole('agent');

        $response = $this->postJson('/v1/customers', [
            'name' => 'Mamie', 'phones' => ['0812345678'],
            'id' => 999, 'ulid' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'created_by' => $other->id,
        ])->assertCreated();

        $customer = Customer::query()->sole();
        expect($customer->id)->not->toBe(999)
            ->and($customer->ulid)->toBe($response->json('data.id'))
            ->and($customer->created_by)->not->toBe($other->id);
    });

    it('🛡️ refuse la création sans la permission', function () {
        signedInAdmin('quality');

        $this->postJson('/v1/customers', ['name' => 'Mamie', 'phones' => ['0812345678']])->assertForbidden();
        expect(Customer::query()->count())->toBe(0);
    });
});

// --- Fiche et modification ------------------------------------------------------

describe('fiche', function () {
    it('affiche la fiche (lecture seule pour la qualité)', function () {
        signedInAdmin('quality');
        $customer = customerWithPhone('+243812345678', ['name' => 'Mamie Kabongo']);

        $this->getJson("/v1/customers/{$customer->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->ulid)
            ->assertJsonPath('data.phones.0.number', '+243812345678');
    });

    it('🛡️ n\'expose jamais l\'identifiant interne', function () {
        signedInAdmin('agent');
        $customer = customerWithPhone('+243812345678');

        $this->getJson("/v1/customers/{$customer->id}")->assertNotFound();
        $this->getJson("/v1/customers/{$customer->ulid}")->assertJsonMissingPath('data.created_by');
    });

    it('modifie l\'identité et trace avant/après', function () {
        $agent = signedInAdmin('agent');
        $customer = customerWithPhone('+243812345678', ['name' => 'Mamie', 'email' => null]);

        $this->patchJson("/v1/customers/{$customer->ulid}", ['name' => 'Mamie Kabongo', 'email' => 'mamie@example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Mamie Kabongo')
            ->assertJsonPath('data.email', 'mamie@example.com');

        $audit = AuditLog::query()->where('action', 'customer.updated')->sole();
        expect($audit->actor_id)->toBe($agent->id)
            ->and($audit->changes)->toEqual([
                'before' => ['name' => 'Mamie', 'email' => null],
                'after' => ['name' => 'Mamie Kabongo', 'email' => 'mamie@example.com'],
            ]);
    });

    it('remplace la liste des numéros', function () {
        signedInAdmin('agent');
        $customer = customerWithPhone('+243812345678');

        $this->patchJson("/v1/customers/{$customer->ulid}", ['phones' => ['0991234567', '0812345678']])
            ->assertOk()
            ->assertJsonPath('data.phones.0.number', '+243991234567')
            ->assertJsonPath('data.phones.0.is_primary', true)
            ->assertJsonCount(2, 'data.phones');
    });

    it('refuse de prendre le numéro d\'un autre client (409)', function () {
        signedInAdmin('agent');
        $other = customerWithPhone('+243991234567');
        $customer = customerWithPhone('+243812345678');

        $this->patchJson("/v1/customers/{$customer->ulid}", ['phones' => ['0991234567']])
            ->assertStatus(409)
            ->assertJsonPath('existing_customer_id', $other->ulid);

        expect($customer->phones()->pluck('phone')->all())->toBe(['+243812345678']);
    });

    it('n\'écrit pas d\'audit si rien ne change', function () {
        signedInAdmin('agent');
        $customer = customerWithPhone('+243812345678', ['name' => 'Mamie']);

        $this->patchJson("/v1/customers/{$customer->ulid}", ['name' => 'Mamie', 'phones' => ['0812345678']])->assertOk();

        expect(AuditLog::query()->where('action', 'customer.updated')->count())->toBe(0);
    });

    it('🛡️ refuse la modification sans la permission', function () {
        signedInAdmin('quality');
        $customer = customerWithPhone('+243812345678', ['name' => 'Mamie']);

        $this->patchJson("/v1/customers/{$customer->ulid}", ['name' => 'Pirate'])->assertForbidden();
        expect($customer->fresh()?->name)->toBe('Mamie');
    });
});
