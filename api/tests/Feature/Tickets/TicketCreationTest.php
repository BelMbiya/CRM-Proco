<?php

/*
 * US-1.2 — Créer un ticket : référence atomique, file de l'équipe, idempotence.
 */

use App\Contracts\SettingsRepository;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatusHistory;
use App\Services\Tickets\TicketReferenceGenerator;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ticketPayload(array $overrides = []): array
{
    return array_merge([
        'customer_id' => Customer::factory()->withPhone()->create()->ulid,
        'category_id' => TicketCategory::factory()->create()->ulid,
        'channel' => 'phone',
        'priority' => 'high',
        'subject' => 'Facture de novembre incorrecte',
        'description' => 'Le client conteste un montant facturé deux fois.',
    ], $overrides);
}

describe('création', function () {
    it('crée le ticket dans la file de l\'équipe de l\'agent, au statut nouveau', function () {
        $this->travelTo(now()->setDate(2026, 11, 20));
        $team = Team::factory()->create();
        $agent = signedInMember($team);
        $payload = ticketPayload();

        $response = $this->postJson('/v1/tickets', $payload)->assertCreated();

        $response->assertJsonPath('data.reference', 'PRC-2026-000001')
            ->assertJsonPath('data.status.value', 'new')
            ->assertJsonPath('data.status.label', 'Nouveau')
            ->assertJsonPath('data.priority.value', 'high')
            ->assertJsonPath('data.channel.value', 'phone')
            ->assertJsonPath('data.team.id', $team->ulid)
            ->assertJsonPath('data.customer.id', $payload['customer_id'])
            ->assertJsonPath('data.category.id', $payload['category_id'])
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.version', 1);

        $ticket = Ticket::query()->sole();
        expect($ticket->created_by)->toBe($agent->id);

        $history = TicketStatusHistory::query()->sole();
        expect($history->from_status)->toBeNull()
            ->and($history->to_status->value)->toBe('new')
            ->and($history->actor_id)->toBe($agent->id);

        expect(AuditLog::query()->where('action', 'ticket.created')->sole()->target_id)->toBe($ticket->ulid);
    });

    it('attribue des références consécutives, remises à zéro chaque année', function () {
        signedInMember(Team::factory()->create());

        $this->travelTo(now()->setDate(2026, 12, 31));
        expect($this->postJson('/v1/tickets', ticketPayload())->json('data.reference'))->toBe('PRC-2026-000001');
        expect($this->postJson('/v1/tickets', ticketPayload())->json('data.reference'))->toBe('PRC-2026-000002');

        $this->travelTo(now()->setDate(2027, 1, 1));
        expect($this->postJson('/v1/tickets', ticketPayload())->json('data.reference'))->toBe('PRC-2027-000001');
    });

    it('utilise le préfixe défini dans les paramètres de l\'entreprise', function () {
        $this->travelTo(now()->setDate(2026, 11, 20));
        signedInMember(Team::factory()->create());
        app(SettingsRepository::class)->put(['ticket_reference_prefix' => 'ACME'], null);

        expect($this->postJson('/v1/tickets', ticketPayload())->json('data.reference'))->toBe('ACME-2026-000001');
    });

    it('⚡ ne laisse aucun trou si la création échoue après l\'attribution', function () {
        $generator = app(TicketReferenceGenerator::class);

        try {
            DB::transaction(function () use ($generator) {
                $generator->next(2026);
                throw new RuntimeException('échec simulé');
            });
        } catch (RuntimeException) {
        }

        expect(DB::transaction(fn () => $generator->next(2026)))->toBe(1);
    });

    it('🛡️ ignore les champs que le client ne doit pas fixer', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $other = userWithRole('agent');

        $this->postJson('/v1/tickets', ticketPayload([
            'status' => 'closed', 'assignee_id' => $other->ulid, 'reference' => 'HACK-1', 'version' => 99, 'created_by' => $other->id,
        ]))->assertCreated()
            ->assertJsonPath('data.status.value', 'new')
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.version', 1);

        expect(Ticket::query()->sole()->reference)->not->toBe('HACK-1');
    });
});

describe('équipe', function () {
    it('exige une équipe : un utilisateur sans équipe doit en désigner une', function () {
        signedInAdmin('agent');

        $this->postJson('/v1/tickets', ticketPayload())->assertUnprocessable()->assertJsonValidationErrors('team_id');
    });

    it('permet au superviseur d\'orienter le ticket vers une autre équipe', function () {
        signedInMember(Team::factory()->create(), 'supervisor');
        $target = Team::factory()->create();

        $this->postJson('/v1/tickets', ticketPayload(['team_id' => $target->ulid]))
            ->assertCreated()
            ->assertJsonPath('data.team.id', $target->ulid);
    });

    it('🛡️ interdit à l\'agent de choisir une autre équipe', function () {
        signedInMember(Team::factory()->create());

        $this->postJson('/v1/tickets', ticketPayload(['team_id' => Team::factory()->create()->ulid]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('team_id');
    });

    it('refuse une équipe désactivée', function () {
        signedInMember(Team::factory()->create(), 'supervisor');

        $this->postJson('/v1/tickets', ticketPayload(['team_id' => Team::factory()->create(['is_active' => false])->ulid]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('team_id');
    });
});

describe('validation', function () {
    it('valide les champs', function (Closure $payload, string $field) {
        signedInMember(Team::factory()->create());

        $this->postJson('/v1/tickets', $payload())->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'client inconnu' => [fn () => ticketPayload(['customer_id' => '01JZZZZZZZZZZZZZZZZZZZZZZZ']), 'customer_id'],
        'catégorie désactivée' => [fn () => ticketPayload(['category_id' => TicketCategory::factory()->inactive()->create()->ulid]), 'category_id'],
        'sous-catégorie d\'une catégorie désactivée' => [fn () => ticketPayload([
            'category_id' => TicketCategory::factory()->childOf(TicketCategory::factory()->inactive()->create())->create()->ulid,
        ]), 'category_id'],
        'canal inconnu' => [fn () => ticketPayload(['channel' => 'pigeon']), 'channel'],
        'priorité inconnue' => [fn () => ticketPayload(['priority' => 'urgentissime']), 'priority'],
        'objet manquant' => [fn () => ticketPayload(['subject' => '']), 'subject'],
        'objet trop long' => [fn () => ticketPayload(['subject' => str_repeat('a', 201)]), 'subject'],
        'description manquante' => [fn () => ticketPayload(['description' => null]), 'description'],
        'description trop longue' => [fn () => ticketPayload(['description' => str_repeat('a', 20001)]), 'description'],
    ]);

    it('🛡️ refuse la création sans la permission', function () {
        signedInMember(Team::factory()->create(), 'quality');

        $this->postJson('/v1/tickets', ticketPayload())->assertForbidden();
        expect(Ticket::query()->count())->toBe(0);
    });
});

describe('idempotence', function () {
    it('🛡️ un double envoi avec la même clé ne crée qu\'un ticket', function () {
        signedInMember(Team::factory()->create());
        $payload = ticketPayload();

        $first = $this->postJson('/v1/tickets', $payload, ['Idempotency-Key' => 'b6a1c1f0-5f1e-4f3c-9a0e-2a7d1c9e0f11'])->assertCreated();
        $second = $this->postJson('/v1/tickets', $payload, ['Idempotency-Key' => 'b6a1c1f0-5f1e-4f3c-9a0e-2a7d1c9e0f11'])->assertOk();

        expect($second->json('data.id'))->toBe($first->json('data.id'))
            ->and(Ticket::query()->count())->toBe(1)
            ->and($second->headers->get('Idempotent-Replayed'))->toBe('true');
    });

    it('🛡️ refuse la réutilisation d\'une clé pour une autre demande', function () {
        signedInMember(Team::factory()->create());

        $this->postJson('/v1/tickets', ticketPayload(), ['Idempotency-Key' => 'cle-unique-0001'])->assertCreated();
        $this->postJson('/v1/tickets', ticketPayload(['subject' => 'Autre chose']), ['Idempotency-Key' => 'cle-unique-0001'])
            ->assertUnprocessable()
            ->assertJsonPath('type', config('crm.problem_base_uri').'/idempotency-key-reused');

        expect(Ticket::query()->count())->toBe(1);
    });

    it('les clés sont propres à chaque utilisateur', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $payload = ticketPayload();
        $this->postJson('/v1/tickets', $payload, ['Idempotency-Key' => 'cle-partagee-01'])->assertCreated();

        $this->flushSession();
        app('auth')->forgetGuards();
        signedInMember($team);
        $this->postJson('/v1/tickets', $payload, ['Idempotency-Key' => 'cle-partagee-01'])->assertCreated();

        expect(Ticket::query()->count())->toBe(2);
    });

    it('🛡️ refuse une clé mal formée', function (string $key) {
        signedInMember(Team::factory()->create());

        $this->postJson('/v1/tickets', ticketPayload(), ['Idempotency-Key' => $key])
            ->assertStatus(400)
            ->assertJsonPath('type', config('crm.problem_base_uri').'/invalid-idempotency-key');
    })->with(['court', str_repeat('a', 65), 'clé avec espaces!']);
});
