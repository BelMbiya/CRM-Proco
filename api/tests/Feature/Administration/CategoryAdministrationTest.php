<?php

/*
 * US-1.9 — Arbre des catégories : créer, renommer, désactiver, réordonner.
 * Une catégorie utilisée ne se supprime jamais (désactivation seulement).
 */

use App\Models\AuditLog;
use App\Models\Ticket;
use App\Models\TicketCategory;

beforeEach(fn () => signedInAdmin());

describe('lecture', function () {
    it('renvoie l\'arbre complet, catégories désactivées et usage compris', function () {
        $billing = TicketCategory::factory()->create(['name' => 'Facturation', 'position' => 0]);
        TicketCategory::factory()->childOf($billing)->inactive()->create(['name' => 'Ancienne']);
        Ticket::factory()->create(['category_id' => $billing->id]);

        $this->getJson('/v1/admin/ticket-categories')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Facturation')
            ->assertJsonPath('data.0.tickets_count', 1)
            ->assertJsonPath('data.0.children.0.name', 'Ancienne')
            ->assertJsonPath('data.0.children.0.is_active', false);
    });

    it('🛡️ est réservée à la permission categories.manage', function () {
        $this->flushSession();
        app('auth')->forgetGuards();
        signedInAdmin('supervisor');

        $this->getJson('/v1/admin/ticket-categories')->assertForbidden();
        $this->postJson('/v1/admin/ticket-categories', ['name' => 'Pirate'])->assertForbidden();
    });
});

describe('création', function () {
    it('crée une catégorie racine puis une sous-catégorie, en fin de liste', function () {
        TicketCategory::factory()->create(['position' => 4]);

        $root = $this->postJson('/v1/admin/ticket-categories', ['name' => 'Livraison'])
            ->assertCreated()
            ->assertJsonPath('data.position', 5)
            ->json('data.id');

        $this->postJson('/v1/admin/ticket-categories', ['name' => 'Retard', 'parent_id' => $root])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $root)
            ->assertJsonPath('data.position', 0);

        expect(AuditLog::query()->where('action', 'ticket-category.created')->count())->toBe(2);
    });

    it('refuse un doublon de nom au même niveau, sans tenir compte de la casse', function () {
        TicketCategory::factory()->create(['name' => 'Facturation']);

        $this->postJson('/v1/admin/ticket-categories', ['name' => 'FACTURATION'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    });

    it('autorise le même nom sous deux parents différents', function () {
        $a = TicketCategory::factory()->create();
        $b = TicketCategory::factory()->create();
        TicketCategory::factory()->childOf($a)->create(['name' => 'Autre']);

        $this->postJson('/v1/admin/ticket-categories', ['name' => 'Autre', 'parent_id' => $b->ulid])->assertCreated();
    });

    it('🛡️ limite l\'arbre à deux niveaux', function () {
        $root = TicketCategory::factory()->create();
        $child = TicketCategory::factory()->childOf($root)->create();

        $this->postJson('/v1/admin/ticket-categories', ['name' => 'Trop profond', 'parent_id' => $child->ulid])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');
    });
});

describe('modification', function () {
    it('renomme et désactive, avec audit avant/après', function () {
        $category = TicketCategory::factory()->create(['name' => 'Factu']);

        $this->patchJson("/v1/admin/ticket-categories/{$category->ulid}", ['name' => 'Facturation', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'Facturation')
            ->assertJsonPath('data.is_active', false);

        expect(AuditLog::query()->where('action', 'ticket-category.updated')->sole()->changes)
            ->toEqual(['before' => ['name' => 'Factu', 'is_active' => true], 'after' => ['name' => 'Facturation', 'is_active' => false]]);
    });

    it('réordonne les catégories d\'un même niveau', function () {
        $a = TicketCategory::factory()->create(['name' => 'A', 'position' => 0]);
        $b = TicketCategory::factory()->create(['name' => 'B', 'position' => 1]);
        $c = TicketCategory::factory()->create(['name' => 'C', 'position' => 2]);

        $this->putJson('/v1/admin/ticket-categories/order', ['parent_id' => null, 'ids' => [$c->ulid, $a->ulid, $b->ulid]])
            ->assertOk()
            ->assertJsonPath('data.*.name', ['C', 'A', 'B']);
    });

    it('🛡️ refuse un ordre qui mélange les niveaux ou omet une catégorie', function () {
        $a = TicketCategory::factory()->create();
        $b = TicketCategory::factory()->create();
        $child = TicketCategory::factory()->childOf($a)->create();

        $this->putJson('/v1/admin/ticket-categories/order', ['parent_id' => null, 'ids' => [$a->ulid, $child->ulid]])
            ->assertUnprocessable();
        $this->putJson('/v1/admin/ticket-categories/order', ['parent_id' => null, 'ids' => [$a->ulid]])
            ->assertUnprocessable();
        expect($b->fresh()?->position)->toBe($b->position);
    });
});

describe('suppression', function () {
    it('supprime une catégorie jamais utilisée', function () {
        $category = TicketCategory::factory()->create();

        $this->deleteJson("/v1/admin/ticket-categories/{$category->ulid}")->assertNoContent();
        expect(TicketCategory::query()->count())->toBe(0);
    });

    it('🛡️ refuse de supprimer une catégorie utilisée ou qui a des sous-catégories (409)', function () {
        $used = TicketCategory::factory()->create();
        Ticket::factory()->create(['category_id' => $used->id]);
        $parent = TicketCategory::factory()->create();
        TicketCategory::factory()->childOf($parent)->create();

        $this->deleteJson("/v1/admin/ticket-categories/{$used->ulid}")
            ->assertStatus(409)
            ->assertJsonPath('type', config('crm.problem_base_uri').'/category-in-use');
        $this->deleteJson("/v1/admin/ticket-categories/{$parent->ulid}")->assertStatus(409);

        expect(TicketCategory::query()->count())->toBe(3);
    });
});
