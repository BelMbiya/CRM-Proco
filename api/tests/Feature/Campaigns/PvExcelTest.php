<?php

/*
 * US-3.13 — PV Excel individuel (un appel, un ticket) : mêmes droits et même contenu que le PV PDF.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketComment;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Services\Campaigns\CallDesk;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;

function pvCampaign(User $owner, Team $team): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'RNPS '.Str::random(6), null);
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray(['questions' => [
        ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Bonjour {client.nom}, avez-vous un instant ?',
            'options' => [['key' => 'yes', 'label' => 'Oui'], ['key' => 'no', 'label' => 'Non']]],
        ['key' => 'reason', 'type' => 'multiple_choice', 'label' => 'Raisons',
            'options' => [['key' => 'time', 'label' => 'Pas le temps'], ['key' => 'sms', 'label' => '=SMS']],
            'visible_if' => ['question' => 'consent', 'equals' => ['yes']]],
        ['key' => 'hidden', 'type' => 'short_text', 'label' => 'Question masquée', 'visible_if' => ['question' => 'consent', 'equals' => ['no']]],
        ['key' => 'score', 'type' => 'nps', 'label' => 'Note'],
    ]]), 1);
    $manager->publish($owner, $questionnaire, 2);
    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => Campaign::query()->exists() ? 'Autre campagne' : 'RNPS Novembre', 'sponsor' => 'Vodacom', 'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function pvLogin(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

/** @return list<list<mixed>> */
function pvRows(TestResponse $response): array
{
    $file = tempnam(sys_get_temp_dir(), 'pv').'.xlsx';
    file_put_contents($file, $response->streamedContent());
    $reader = new Reader;
    $reader->open($file);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($file);

    return $rows;
}

function pvValue(array $rows, string $label): mixed
{
    return collect($rows)->first(fn (array $row) => ($row[0] ?? null) === $label)[1] ?? null;
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
    $this->esther = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Esther Lemande']);
    $this->laure = userWithRole('agent', ['team_id' => $this->team->id]);
    $this->campaign = pvCampaign($this->supervisor, $this->team);

    CampaignContact::query()->create(['campaign_id' => $this->campaign->id, 'phone' => '+243815698378', 'name' => 'Kale', 'assigned_to' => $this->esther->id]);
    $desk = app(CallDesk::class);
    $contact = $desk->next($this->esther, $this->campaign->fresh());
    $this->call = $desk->finish($this->esther, $this->campaign->fresh()->load('questionnaireVersion'), $contact, CallOutcome::Completed,
        ['consent' => 'yes', 'reason' => ['time', 'sms'], 'score' => 9], CarbonImmutable::now()->subSeconds(185), null, '=1+1', null);
    $this->url = "/v1/campaigns/{$this->campaign->ulid}/calls/{$this->call->ulid}/pv/excel";
    pvLogin($this->esther);
});

describe('PV d\'un appel', function () {
    it('contient l\'appel, les questions posées et les réponses en clair', function () {
        $response = $this->getJson($this->url)->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('pv-appel-243815698378-2026-11-23.xlsx');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        $rows = pvRows($response);

        expect(pvValue($rows, 'Campagne'))->toBe('RNPS Novembre')
            ->and(pvValue($rows, 'Commanditaire'))->toBe('Vodacom')
            ->and(pvValue($rows, 'Agent'))->toBe('Esther Lemande')
            ->and(pvValue($rows, 'Numéro appelé'))->toBe('+243 815 698 378')
            ->and(pvValue($rows, 'Client'))->toBe('Kale')
            ->and(pvValue($rows, 'Issue'))->toBe('Entretien abouti')
            ->and(pvValue($rows, 'Début de l\'appel'))->toBe('23/11/2026 09:56')
            ->and(pvValue($rows, '1. Bonjour Kale, avez-vous un instant ?'))->toBe('Oui')
            ->and(pvValue($rows, '2. Raisons'))->toBe('Pas le temps ; =SMS')
            ->and(pvValue($rows, '3. Note'))->toBe('9 / 10')
            // Question non posée (condition non remplie) : absente, comme dans le PDF.
            ->and(json_encode($rows, JSON_UNESCAPED_UNICODE))->not->toContain('masquée');
    });

    it('🛡️ neutralise les formules', function () {
        expect(pvValue(pvRows($this->getJson($this->url)), 'Notes de l\'agent'))->toBe("'=1+1");
    });

    it('trace la génération, comme le PDF', function () {
        $this->getJson($this->url)->assertOk();
        $log = AuditLog::query()->where('action', 'campaign.call-pv-generated')->sole();

        expect($log->metadata)->toMatchArray(['call' => $this->call->ulid, 'format' => 'xlsx']);
    });

    it('🛡️ mêmes droits que le PDF : gestionnaire oui, collègue et autre campagne 404', function () {
        pvLogin($this->supervisor);
        $this->getJson($this->url)->assertOk();
        $other = pvCampaign($this->supervisor, $this->team);
        $this->getJson("/v1/campaigns/{$other->ulid}/calls/{$this->call->ulid}/pv/excel")->assertNotFound();

        pvLogin($this->laure);
        $this->getJson($this->url)->assertNotFound();
        expect(AuditLog::query()->where('action', 'campaign.call-pv-generated')->count())->toBe(1);
    });

    it('un appel sans réponse n\'a pas de question', function () {
        $contact = CampaignContact::query()->create(['campaign_id' => $this->campaign->id, 'phone' => '+243815698379', 'assigned_to' => $this->esther->id]);
        $desk = app(CallDesk::class);
        $call = $desk->finish($this->esther, $this->campaign->fresh()->load('questionnaireVersion'), $desk->next($this->esther, $this->campaign->fresh()),
            CallOutcome::NoAnswer, [], CarbonImmutable::now(), null, null, null);
        $rows = pvRows($this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$call->ulid}/pv/excel")->assertOk());

        expect(json_encode($rows, JSON_UNESCAPED_UNICODE))->toContain('Aucune question posée')
            ->and(pvValue($rows, 'Client'))->toBe('Non identifié')
            ->and($contact->exists)->toBeTrue();
    });
});

describe('PV d\'un ticket', function () {
    beforeEach(function () {
        $this->ticket = Ticket::factory()->create([
            'team_id' => $this->team->id, 'assignee_id' => $this->esther->id, 'created_by' => $this->esther->id,
            'customer_id' => Customer::factory()->create(['name' => 'Kale Mbuyi'])->id,
            'subject' => 'Coupure', 'description' => '=cmd()',
        ]);
        TicketComment::query()->create(['ticket_id' => $this->ticket->id, 'author_id' => $this->esther->id, 'body' => 'Réponse visible', 'is_internal' => false]);
        TicketComment::query()->create(['ticket_id' => $this->ticket->id, 'author_id' => $this->esther->id, 'body' => 'Note secrète', 'is_internal' => true]);
    });

    it('contient la fiche, la description et le déroulé, 🛡️ sans les notes internes', function () {
        $rows = pvRows($this->getJson("/v1/tickets/{$this->ticket->ulid}/pv/excel")->assertOk()->assertDownload("pv-{$this->ticket->reference}.xlsx"));
        $content = json_encode($rows, JSON_UNESCAPED_UNICODE);

        expect(pvValue($rows, 'Client'))->toBe('Kale Mbuyi')
            ->and(pvValue($rows, 'Objet'))->toBe('Coupure')
            ->and(pvValue($rows, 'Description'))->toBe("'=cmd()")
            ->and($content)->toContain('a noté un échange client : Réponse visible')->not->toContain('Note secrète');
        expect(AuditLog::query()->where('action', 'ticket.pv-generated')->sole()->metadata)->toMatchArray(['format' => 'xlsx']);
    });

    it('reprend les motifs : assignation, démarrage, note de résolution, clôture', function () {
        $at = now();
        TicketAssignment::query()->create(['ticket_id' => $this->ticket->id, 'actor_id' => $this->supervisor->id, 'to_assignee_id' => $this->esther->id, 'to_team_id' => $this->team->id, 'reason' => 'Spécialiste facturation', 'created_at' => $at]);
        foreach ([['new', 'in_progress', 'start', 'Vérification du compte'], ['in_progress', 'resolved', 'resolve', 'Compteur remplacé'], ['resolved', 'closed', 'close', null]] as $i => [$from, $to, $transition, $reason]) {
            TicketStatusHistory::query()->create(['ticket_id' => $this->ticket->id, 'from_status' => $from, 'to_status' => $to, 'transition' => $transition, 'reason' => $reason, 'actor_id' => $this->esther->id, 'created_at' => $at->copy()->addMinutes($i + 1)]);
        }

        $content = json_encode(pvRows($this->getJson("/v1/tickets/{$this->ticket->ulid}/pv/excel")->assertOk()), JSON_UNESCAPED_UNICODE);

        expect($content)->toContain('Motif : Spécialiste facturation')
            ->toContain('a démarré le traitement — Motif : Vérification du compte')
            ->toContain('a résolu le ticket — Note de résolution : Compteur remplacé')
            ->toContain('a clos le ticket"');
    });

    it('🛡️ hors périmètre : 404', function () {
        $foreign = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);
        $this->getJson("/v1/tickets/{$foreign->ulid}/pv/excel")->assertNotFound();
    });
});
