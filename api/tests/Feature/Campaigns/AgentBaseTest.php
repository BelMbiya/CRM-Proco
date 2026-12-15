<?php

/*
 * Bases d'appel par agent (US-B1, US-B2) — chaque numéro appartient à au plus un agent ; « Appel
 * suivant » (et l'appel automatique) ne puise que dans la base de l'agent ; le superviseur ou la
 * qualité répartit les numéros non attribués et peut retirer la base d'un agent.
 */

use App\Contracts\SettingsRepository;
use App\Models\AuditLog;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

function baseContact(Campaign $campaign, string $phone, ?User $agent, array $attributes = []): CampaignContact
{
    return CampaignContact::query()->create(array_merge([
        'campaign_id' => $campaign->id,
        'phone' => $phone,
        'assigned_to' => $agent?->id,
    ], $attributes));
}

function phoneNumber(int $index): string
{
    return '+24381'.str_pad((string) (5000000 + $index), 7, '0', STR_PAD_LEFT);
}

function assignments(Campaign $campaign): TestResponse
{
    return test()->getJson("/v1/campaigns/{$campaign->ulid}/assignments");
}

function distribute(Campaign $campaign, array $agents, string $mode = 'equal', bool $dryRun = false): TestResponse
{
    return test()->postJson("/v1/campaigns/{$campaign->ulid}/assignments", [
        'agents' => array_map(fn (User $agent) => $agent->ulid, $agents),
        'mode' => $mode,
        'dry_run' => $dryRun,
    ]);
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    $this->campaign = deskCampaign($this->supervisor, $this->team);
    $this->awa = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Awa Diallo', 'username' => 'awa.diallo']);
    $this->fatou = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Fatou Konaté', 'username' => 'fatou.konate']);
    enableTwoFactor($this->supervisor);
    enableTwoFactor($this->awa);
    enableTwoFactor($this->fatou);
});

describe('US-B1 — un agent n\'appelle que sa base', function () {
    it('« Appel suivant » ne sert que les numéros de l\'agent, jamais ceux d\'un collègue ni les non attribués', function () {
        baseContact($this->campaign, phoneNumber(1), $this->fatou);
        baseContact($this->campaign, phoneNumber(2), null);
        $mine = baseContact($this->campaign, phoneNumber(3), $this->awa);

        deskAs($this->awa);
        nextCall($this->campaign)->assertOk()->assertJsonPath('data.contact.id', $mine->ulid);
        finishCall($this->campaign, $mine->ulid, ['outcome' => 'refused'])->assertCreated();

        nextCall($this->campaign)->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.reason', 'base_finished')
            ->assertJsonPath('meta.base', ['total' => 1, 'to_call' => 0, 'callbacks' => 0, 'done' => 1]);
    });

    it('aucun numéro attribué : raison « no_base », distincte d\'une base terminée', function () {
        baseContact($this->campaign, phoneNumber(1), null);

        deskAs($this->awa);
        nextCall($this->campaign)->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.reason', 'no_base');
    });

    it('numéros en attente de relance : « nothing_due » avec la prochaine échéance, pas « base terminée »', function () {
        $contact = baseContact($this->campaign, phoneNumber(1), $this->awa);
        deskAs($this->awa);
        nextCall($this->campaign);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'no_answer'])->assertCreated();

        nextCall($this->campaign)->assertOk()
            ->assertJsonPath('meta.reason', 'nothing_due')
            ->assertJsonPath('meta.next_due_at', fn ($at) => $at !== null)
            ->assertJsonPath('meta.base.to_call', 1);
    });

    it('le poste d\'appel lit les compteurs de sa base', function () {
        baseContact($this->campaign, phoneNumber(1), $this->awa);
        baseContact($this->campaign, phoneNumber(2), $this->awa, ['status' => 'callback', 'callback_at' => now()->addHour()]);
        baseContact($this->campaign, phoneNumber(3), $this->awa, ['status' => 'completed']);
        baseContact($this->campaign, phoneNumber(4), $this->fatou);

        deskAs($this->awa);
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/base")
            ->assertOk()
            ->assertExactJson(['data' => ['total' => 3, 'to_call' => 1, 'callbacks' => 1, 'done' => 1]]);
    });

    it('un appel abandonné (bail expiré) revient dans la base de l\'agent, pas chez un collègue', function () {
        baseContact($this->campaign, phoneNumber(1), $this->awa);
        deskAs($this->awa);
        nextCall($this->campaign)->assertOk();

        $this->travel(31)->minutes();
        deskAs($this->fatou);
        nextCall($this->campaign)->assertJsonPath('data', null);

        deskAs($this->awa);
        nextCall($this->campaign)->assertJsonPath('data.contact.phone', phoneNumber(1));
    });

    it('un rappel reste à l\'agent, même très en retard (plus de délai de grâce)', function () {
        $contact = baseContact($this->campaign, phoneNumber(1), $this->awa);
        deskAs($this->awa);
        nextCall($this->campaign);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'callback', 'callback_at' => now()->addHour()->toIso8601String(), 'answers' => ['consent' => 'yes']]);

        $this->travel(1)->day();
        deskAs($this->fatou);
        nextCall($this->campaign)->assertJsonPath('data', null);

        deskAs($this->awa);
        nextCall($this->campaign)->assertJsonPath('data.contact.id', $contact->ulid)->assertJsonPath('data.contact.is_callback', true);
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/callbacks")->assertJsonCount(0, 'data');
    });

    it('un numéro composé par l\'agent entre dans sa base', function () {
        deskAs($this->awa);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/dial", ['phone' => '0815698378'])->assertOk();

        expect(CampaignContact::query()->where('phone', '+243815698378')->sole()->assigned_to)->toBe($this->awa->id);
    });

    it('un numéro non attribué composé à la main rejoint la base de l\'agent', function () {
        $contact = baseContact($this->campaign, '+243815698378', null);
        deskAs($this->awa);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/dial", ['phone' => '0815698378'])->assertOk();

        expect($contact->fresh()?->assigned_to)->toBe($this->awa->id);
    });

    it('appel hors base : composer un numéro de la base d\'un collègue est permis, sa base reste inchangée', function () {
        $theirs = baseContact($this->campaign, '+243815698378', $this->fatou);
        deskAs($this->awa);

        $response = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/dial", ['phone' => '0815698378'])
            ->assertOk()
            ->assertJsonPath('data.contact.id', $theirs->ulid);

        $fresh = $theirs->fresh();
        expect($fresh?->assigned_to)->toBe($this->fatou->id)          // base du collègue inchangée
            ->and($fresh?->reserved_by)->toBe($this->awa->id)          // réservé à l'agent qui appelle
            ->and($response->getContent())->not->toContain('Fatou');  // collègue jamais nommé
    });

    it('🛡️ appel hors base tracé : audit au nom de l\'agent, marqué hors base', function () {
        baseContact($this->campaign, '+243815698378', $this->fatou);
        deskAs($this->awa);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/dial", ['phone' => '0815698378'])->assertOk();

        $log = AuditLog::query()->where('action', 'campaign.contact-dialed')->latest('id')->firstOrFail();
        expect($log->actor_id)->toBe($this->awa->id)
            ->and($log->metadata['outside_base'] ?? null)->toBeTrue();
    });

    it('appel hors base conclu par l\'agent : la tentative est à son nom, le numéro reste au collègue', function () {
        $theirs = baseContact($this->campaign, '+243815698378', $this->fatou);
        deskAs($this->awa);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/dial", ['phone' => '0815698378'])->assertOk();

        finishCall($this->campaign, $theirs->ulid, ['outcome' => 'refused'])->assertCreated();

        expect(CallAttempt::query()->where('campaign_contact_id', $theirs->id)->sole()->agent_id)->toBe($this->awa->id)
            ->and($theirs->fresh()?->assigned_to)->toBe($this->fatou->id);
    });

    it('⚡ 🛡️ collègue déjà en ligne avec ce numéro : refusé (409), jamais appelé à deux', function () {
        baseContact($this->campaign, '+243815698378', $this->fatou);
        deskAs($this->fatou);
        nextCall($this->campaign)->assertOk();

        deskAs($this->awa);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/dial", ['phone' => '0815698378'])
            ->assertStatus(409)
            ->assertJsonPath('type', fn ($type) => str_ends_with($type, 'contact-in-progress'));
    });

    it('🛡️ conclure ou rendre un numéro de la base d\'un collègue est impossible (409)', function () {
        $theirs = baseContact($this->campaign, phoneNumber(1), $this->fatou);
        deskAs($this->fatou);
        nextCall($this->campaign);

        deskAs($this->awa);
        finishCall($this->campaign, $theirs->ulid, ['outcome' => 'refused'])->assertStatus(409);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$theirs->ulid}/release")->assertStatus(409);
    });

    it('⚡ deux onglets du même agent ne reçoivent jamais deux numéros à la fois', function () {
        baseContact($this->campaign, phoneNumber(1), $this->awa);
        baseContact($this->campaign, phoneNumber(2), $this->awa);
        deskAs($this->awa);

        $first = nextCall($this->campaign)->json('data.contact.id');
        expect(nextCall($this->campaign)->json('data.contact.id'))->toBe($first);
    });
});

describe('US-B2 — répartir les numéros', function () {
    beforeEach(fn () => deskAs($this->supervisor));

    it('liste les agents éligibles avec leur base et le nombre de numéros non attribués', function () {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        baseContact($this->campaign, phoneNumber(1), $this->awa);
        baseContact($this->campaign, phoneNumber(2), $this->awa, ['status' => 'completed']);
        baseContact($this->campaign, phoneNumber(3), null);
        baseContact($this->campaign, phoneNumber(4), null, ['status' => 'refused']);

        $response = assignments($this->campaign)->assertOk()->assertJsonPath('data.unassigned', 1);
        $agents = collect($response->json('data.agents'))->keyBy('id');

        // Les superviseurs de l'équipe passent aussi des appels : ils peuvent recevoir une base.
        expect($agents)->toHaveCount(3)
            ->and($agents->has($this->supervisor->ulid))->toBeTrue()
            ->and($agents->has($outsider->ulid))->toBeFalse()
            ->and($agents[$this->awa->ulid])->toMatchArray(['name' => 'Awa Diallo', 'total' => 2, 'remaining' => 1, 'done' => 1, 'eligible' => true])
            ->and($agents[$this->fatou->ulid])->toMatchArray(['total' => 0, 'remaining' => 0]);
    });

    it('parts égales : aperçu sans effet, puis répartition effective et auditée', function () {
        foreach (range(1, 5) as $i) {
            baseContact($this->campaign, phoneNumber($i), null);
        }

        distribute($this->campaign, [$this->awa, $this->fatou], dryRun: true)->assertOk()
            ->assertJsonPath('data.applied', false)
            ->assertJsonPath('data.allocations', [
                ['agent_id' => $this->awa->ulid, 'name' => 'Awa Diallo', 'count' => 3],
                ['agent_id' => $this->fatou->ulid, 'name' => 'Fatou Konaté', 'count' => 2],
            ]);
        expect(CampaignContact::query()->whereNotNull('assigned_to')->count())->toBe(0);

        distribute($this->campaign, [$this->awa, $this->fatou])->assertOk()->assertJsonPath('data.applied', true);

        expect(CampaignContact::query()->where('assigned_to', $this->awa->id)->count())->toBe(3)
            ->and(CampaignContact::query()->where('assigned_to', $this->fatou->id)->count())->toBe(2)
            ->and(DB::table('audit_logs')->where('action', 'campaign.contacts-distributed')->count())->toBe(1);
    });

    it('équilibrer : l\'agent le moins chargé reçoit davantage', function () {
        foreach (range(1, 4) as $i) {
            baseContact($this->campaign, phoneNumber($i), $this->awa);
        }
        foreach (range(5, 10) as $i) {
            baseContact($this->campaign, phoneNumber($i), null);
        }

        distribute($this->campaign, [$this->awa, $this->fatou], 'balance')->assertOk();

        expect(CampaignContact::query()->where('assigned_to', $this->awa->id)->count())->toBe(5)
            ->and(CampaignContact::query()->where('assigned_to', $this->fatou->id)->count())->toBe(5);
    });

    it('ne répartit jamais un numéro clos ni un numéro déjà attribué', function () {
        baseContact($this->campaign, phoneNumber(1), null, ['status' => 'completed']);
        baseContact($this->campaign, phoneNumber(2), $this->fatou);
        baseContact($this->campaign, phoneNumber(3), null);

        distribute($this->campaign, [$this->awa])->assertOk();

        expect(CampaignContact::query()->where('assigned_to', $this->awa->id)->pluck('phone')->all())->toBe([phoneNumber(3)]);
    });

    it('⚡ deux répartitions simultanées n\'attribuent jamais un numéro deux fois', function () {
        foreach (range(1, 6) as $i) {
            baseContact($this->campaign, phoneNumber($i), null);
        }

        distribute($this->campaign, [$this->awa])->assertOk();
        // La seconde demande arrive juste après : il ne reste plus rien à répartir.
        distribute($this->campaign, [$this->fatou])->assertOk()->assertJsonPath('data.allocations.0.count', 0);

        expect(CampaignContact::query()->where('assigned_to', $this->awa->id)->count())->toBe(6)
            ->and(CampaignContact::query()->where('assigned_to', $this->fatou->id)->count())->toBe(0);
    });

    it('retirer la base d\'un agent : ses numéros non terminés redeviennent non attribués', function () {
        baseContact($this->campaign, phoneNumber(1), $this->awa);
        baseContact($this->campaign, phoneNumber(2), $this->awa, ['status' => 'callback', 'callback_at' => now()->addHour()]);
        baseContact($this->campaign, phoneNumber(3), $this->awa, ['status' => 'completed']);

        $this->deleteJson("/v1/campaigns/{$this->campaign->ulid}/assignments/{$this->awa->ulid}")
            ->assertOk()->assertJsonPath('data.released', 2);

        expect(CampaignContact::query()->whereNull('assigned_to')->count())->toBe(2)
            // L'historique reste attaché à l'agent qui a traité le numéro.
            ->and(CampaignContact::query()->where('phone', phoneNumber(3))->sole()->assigned_to)->toBe($this->awa->id)
            ->and(DB::table('audit_logs')->where('action', 'campaign.base-released')->count())->toBe(1);
    });

    it('⚡ retirer une base pendant un appel : l\'appel se conclut, le numéro reste ensuite non attribué', function () {
        $contact = baseContact($this->campaign, phoneNumber(1), $this->awa);
        deskAs($this->awa);
        nextCall($this->campaign)->assertOk();

        deskAs($this->supervisor);
        $this->deleteJson("/v1/campaigns/{$this->campaign->ulid}/assignments/{$this->awa->ulid}")->assertOk();

        deskAs($this->awa);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'no_answer'])->assertCreated();
        expect($contact->fresh()?->assigned_to)->toBeNull();

        // Un numéro en cours dont le bail a expiré redevient répartissable.
        $stalled = baseContact($this->campaign, phoneNumber(2), null, ['status' => 'in_progress', 'reserved_by' => $this->awa->id, 'reserved_until' => now()->subMinute()]);
        deskAs($this->supervisor);
        distribute($this->campaign, [$this->fatou])->assertOk();
        expect($stalled->fresh())->status->value->toBe('pending')->assigned_to->toBe($this->fatou->id)->reserved_by->toBeNull();
    });

    it('🛡️ un agent ne peut ni lire les bases, ni répartir, ni retirer (403)', function () {
        deskAs($this->awa);

        assignments($this->campaign)->assertForbidden();
        distribute($this->campaign, [$this->awa])->assertForbidden();
        $this->deleteJson("/v1/campaigns/{$this->campaign->ulid}/assignments/{$this->fatou->ulid}")->assertForbidden();
    });

    it('🛡️ la qualité peut répartir (même droit que le superviseur)', function () {
        $quality = userWithRole('quality');
        enableTwoFactor($quality);
        deskAs($quality);
        baseContact($this->campaign, phoneNumber(1), null);

        distribute($this->campaign, [$this->awa])->assertOk();
    });

    it('🛡️ attribuer à un utilisateur hors des équipes de la campagne, sans droit d\'appeler ou désactivé : 422', function () {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        $noCall = userWithRole('quality', ['team_id' => $this->team->id]);
        $inactive = userWithRole('agent', ['team_id' => $this->team->id, 'is_active' => false]);
        baseContact($this->campaign, phoneNumber(1), null);

        foreach ([$outsider, $noCall, $inactive] as $user) {
            distribute($this->campaign, [$user])->assertUnprocessable()->assertJsonValidationErrors('agents.0');
        }
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/assignments", ['agents' => ['01jabcdefghjkmnpqrstvwxyz0'], 'mode' => 'equal'])
            ->assertUnprocessable();
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/assignments", ['agents' => [$this->awa->ulid], 'mode' => 'random'])
            ->assertJsonValidationErrors('mode');
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/assignments", ['agents' => [$this->awa->ulid, $this->awa->ulid], 'mode' => 'equal'])
            ->assertJsonValidationErrors('agents.1');
    });

    it('🛡️ `assigned_to` n\'est jamais modifiable par l\'ajout manuel d\'un numéro (mass assignment)', function () {
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contacts", ['phone' => '0815698378', 'assigned_to' => $this->awa->id])
            ->assertCreated();

        expect(CampaignContact::query()->sole()->assigned_to)->toBeNull();
    });

    it('🛡️ campagne inconnue : 404', function () {
        $this->getJson('/v1/campaigns/01jabcdefghjkmnpqrstvwxyz0/assignments')->assertNotFound();
    });

    it('campagne terminée : la répartition est refusée (409)', function () {
        $this->campaign->forceFill(['status' => 'completed'])->save();
        baseContact($this->campaign, phoneNumber(1), null);

        distribute($this->campaign, [$this->awa])->assertStatus(409);
    });

    it('⚙️ l\'appel suivant reste une lecture indexée par agent', function () {
        $indexes = collect(DB::select("SELECT indexdef FROM pg_indexes WHERE tablename = 'campaign_contacts'"))->pluck('indexdef')->implode("\n");

        expect($indexes)->toContain('(campaign_id, assigned_to, status');
    });
});

function distributeTo(Campaign $campaign, array $payload, bool $dryRun = false): TestResponse
{
    return test()->postJson("/v1/campaigns/{$campaign->ulid}/assignments", array_merge(['mode' => 'equal', 'dry_run' => $dryRun], $payload));
}

describe('US-B2 bis — répartir par équipe (grands centres d\'appels)', function () {
    beforeEach(fn () => deskAs($this->supervisor));

    it('l\'aperçu des bases donne les équipes de la campagne et l\'équipe de chaque agent', function () {
        userWithRole('agent', ['team_id' => $this->team->id, 'is_active' => false]);

        $data = assignments($this->campaign)->assertOk()->json('data');

        expect($data['teams'])->toBe([['id' => $this->team->ulid, 'name' => $this->team->name, 'eligible' => 3]])
            ->and(collect($data['agents'])->firstWhere('id', $this->awa->ulid)['team'])->toBe(['id' => $this->team->ulid, 'name' => $this->team->name]);
    });

    it('choisir une équipe : tous ses membres éligibles reçoivent une part, les autres non', function () {
        $other = Team::factory()->create();
        $this->campaign->teams()->attach($other->id);
        $elsewhere = userWithRole('agent', ['team_id' => $other->id]);
        $inactive = userWithRole('agent', ['team_id' => $this->team->id, 'is_active' => false]);
        foreach (range(1, 6) as $i) {
            baseContact($this->campaign, phoneNumber($i), null);
        }

        $plan = distributeTo($this->campaign, ['teams' => [$this->team->ulid]], dryRun: true)->assertOk()->json('data.allocations');
        expect(collect($plan)->pluck('count', 'agent_id')->all())->toEqualCanonicalizing([
            $this->supervisor->ulid => 2, $this->awa->ulid => 2, $this->fatou->ulid => 2,
        ]);

        distributeTo($this->campaign, ['teams' => [$this->team->ulid]])->assertOk();
        expect(CampaignContact::query()->whereIn('assigned_to', [$elsewhere->id, $inactive->id])->count())->toBe(0)
            ->and(CampaignContact::query()->whereNull('assigned_to')->count())->toBe(0);
    });

    it('équipes et agents se combinent, sans compter deux fois un agent', function () {
        $other = Team::factory()->create();
        $this->campaign->teams()->attach($other->id);
        $kale = userWithRole('agent', ['team_id' => $other->id]);
        foreach (range(1, 8) as $i) {
            baseContact($this->campaign, phoneNumber($i), null);
        }

        $plan = distributeTo($this->campaign, ['teams' => [$this->team->ulid], 'agents' => [$this->awa->ulid, $kale->ulid]], dryRun: true)
            ->assertOk()->json('data.allocations');

        expect($plan)->toHaveCount(4)
            ->and(collect($plan)->sum('count'))->toBe(8)
            ->and(collect($plan)->pluck('count')->unique()->values()->all())->toBe([2]);
    });

    it('🛡️ équipe hors campagne ou inconnue : 422 ; ni équipe ni agent : 422', function () {
        $foreign = Team::factory()->create();
        userWithRole('agent', ['team_id' => $foreign->id]);

        distributeTo($this->campaign, ['teams' => [$foreign->ulid]])->assertJsonValidationErrors('teams.0');
        distributeTo($this->campaign, ['teams' => ['01jabcdefghjkmnpqrstvwxyz0']])->assertJsonValidationErrors('teams.0');
        distributeTo($this->campaign, ['teams' => ['pas-un-ulid']])->assertJsonValidationErrors('teams.0');
        distributeTo($this->campaign, [])->assertJsonValidationErrors(['agents', 'teams']);
    });

    it('🛡️ une équipe sans aucun agent éligible est refusée (422), rien n\'est attribué', function () {
        $empty = Team::factory()->create();
        $this->campaign->teams()->attach($empty->id);
        userWithRole('agent', ['team_id' => $empty->id, 'is_active' => false]);
        baseContact($this->campaign, phoneNumber(1), null);

        distributeTo($this->campaign, ['teams' => [$empty->ulid]])->assertJsonValidationErrors('teams');
        expect(CampaignContact::query()->whereNotNull('assigned_to')->count())->toBe(0);
    });

    it('🛡️ au plus 1000 agents et 100 équipes par demande', function () {
        $ulids = array_map(fn () => strtolower((string) Str::ulid()), range(1, 1001));
        distributeTo($this->campaign, ['agents' => $ulids])->assertJsonValidationErrors('agents');
        distributeTo($this->campaign, ['teams' => array_slice($ulids, 0, 101)])->assertJsonValidationErrors('teams');
    });

    it('⚡ le nombre de requêtes SQL ne dépend pas du nombre d\'agents de l\'équipe', function () {
        foreach (range(1, 40) as $i) {
            baseContact($this->campaign, phoneNumber($i), null);
        }
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            distributeTo($this->campaign, ['teams' => [$this->team->ulid]], dryRun: true)->assertOk();

            return count(DB::getQueryLog());
        };

        $count(); // Chauffe : cache des permissions chargé une fois.
        $few = $count();
        foreach (range(1, 25) as $ignored) {
            userWithRole('agent', ['team_id' => $this->team->id]);
        }

        expect($count())->toBe($few);
    });
});
