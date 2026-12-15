<?php

namespace App\Services\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\AnswerValidator;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CallWindow;
use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\ContactLifecycle;
use App\Domain\Campaign\ContactStatus;
use App\Domain\Shared\PhoneNumber;
use App\Enums\Setting;
use App\Exceptions\Http\ProblemException;
use App\Jobs\RegisterCalledCustomer;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Customers\CustomerPhoneBook;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Poste d'appel (US-3.5) — Facade sur la file d'appels d'une campagne.
 *
 * Bases d'appel (US-B1) : « appel suivant » ne sert QUE la base de l'agent (`assigned_to`) ; un numéro
 * non attribué n'est servi à personne. Ses rappels et ses appels abandonnés lui reviennent.
 * Appel hors base (US-B5) : l'agent peut aussi composer un numéro ou appeler un client du CRM ; un
 * numéro libre rejoint sa base, celui d'un collègue y reste (appel tracé « hors base » dans l'audit).
 *
 * Concurrence : « appel suivant » réserve UN contact par une requête `FOR UPDATE SKIP LOCKED`
 * (deux agents simultanés ne reçoivent jamais le même numéro) ; la réservation est un BAIL de
 * 30 min, libéré d'office si l'agent disparaît. Conclure un appel exige de détenir la réservation
 * (sinon 409) : pas de double enregistrement, pas d'écriture sur l'appel d'un collègue.
 */
class CallDesk
{
    public const LEASE_MINUTES = 30;

    /** Durée d'appel plausible : au-delà, l'heure de début envoyée par le navigateur est bornée. */
    private const MAX_CALL_HOURS = 4;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CustomerPhoneBook $phoneBook,
        private readonly CustomerProfileRecorder $profile,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Contact à appeler maintenant : la réservation en cours de l'agent, sinon le suivant dans la
     * file (ses rappels échus d'abord), sinon null.
     */
    public function next(User $agent, Campaign $campaign): ?CampaignContact
    {
        $this->ensureCallable($campaign);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($agent, $campaign, $now): ?CampaignContact {
            $current = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->where('status', ContactStatus::InProgress)
                ->where('reserved_by', $agent->id)
                ->where('reserved_until', '>', $now)
                ->first();

            if ($current !== null) {
                return $current;
            }

            $row = DB::selectOne(<<<'SQL'
                SELECT id FROM campaign_contacts
                WHERE campaign_id = :campaign AND assigned_to = :agent AND (
                       (status = 'callback' AND callback_at <= :now1)
                    OR (status = 'pending' AND (next_attempt_at IS NULL OR next_attempt_at <= :now2))
                    OR (status = 'in_progress' AND reserved_until < :now3)
                )
                ORDER BY CASE WHEN status = 'callback' THEN 0 ELSE 1 END, callback_at NULLS LAST, next_attempt_at NULLS FIRST, id
                LIMIT 1
                FOR UPDATE SKIP LOCKED
            SQL, [
                'campaign' => $campaign->id,
                'now1' => $now, 'now2' => $now, 'now3' => $now,
                'agent' => $agent->id,
            ]);

            if ($row === null) {
                return null;
            }

            /** @var CampaignContact $contact */
            $contact = CampaignContact::query()->findOrFail($row->id);
            $contact->forceFill([
                'status' => ContactStatus::InProgress,
                'reserved_by' => $agent->id,
                'reserved_until' => $now->addMinutes(self::LEASE_MINUTES),
            ]);
            $this->recognize($contact);
            $contact->save();

            return $contact;
        });
    }

    /**
     * Numéro saisi par l'agent (hors liste, ou un autre numéro donné par le client) : ajouté à la
     * campagne s'il n'y est pas (ON CONFLICT DO NOTHING, jamais de doublon), puis réservé pour lui
     * sous verrou de ligne. Mêmes garde-fous qu'« Appel suivant » : fenêtre d'appel, un seul appel
     * ouvert par agent, un numéro jamais pris à deux, un numéro clos jamais rappelé.
     * Un contact « injoignable » peut être rappelé à la main : c'est une décision de l'agent.
     */
    public function dial(User $agent, Campaign $campaign, PhoneNumber $phone, ?string $name): CampaignContact
    {
        $this->ensureCallable($campaign);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($agent, $campaign, $phone, $name, $now): CampaignContact {
            $open = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->where('status', ContactStatus::InProgress)
                ->where('reserved_by', $agent->id)
                ->where('reserved_until', '>', $now)
                ->exists();
            if ($open) {
                throw ProblemException::callInProgress();
            }

            $added = DB::table('campaign_contacts')->insertOrIgnore([
                'ulid' => strtolower((string) Str::ulid()),
                'campaign_id' => $campaign->id,
                'phone' => $phone->e164,
                'name' => $name,
                'status' => ContactStatus::Pending->value,
                'attempts' => 0,
                'assigned_to' => $agent->id,
                'assigned_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]) === 1;

            /** @var CampaignContact $contact */
            $contact = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->where('phone', $phone->e164)
                ->lockForUpdate()
                ->firstOrFail();

            // Appel hors base : l'agent peut composer le numéro de la base d'un collègue ; ce numéro
            // RESTE dans la base du collègue (rappels, suite du suivi), l'appel est tracé à son nom.
            $outsideBase = $contact->assigned_to !== null && $contact->assigned_to !== $agent->id;

            if ($contact->status->isFinal() && $contact->status !== ContactStatus::Exhausted) {
                throw ProblemException::contactClosed($contact->status->label());
            }
            $heldByColleague = $contact->status === ContactStatus::InProgress
                && $contact->reserved_by !== $agent->id
                && $contact->reserved_until !== null && $contact->reserved_until->greaterThan($now);
            if ($heldByColleague) {
                throw ProblemException::contactInProgress();
            }

            $contact->forceFill([
                'status' => ContactStatus::InProgress,
                'reserved_by' => $agent->id,
                'reserved_until' => $now->addMinutes(self::LEASE_MINUTES),
                'name' => $contact->name ?? $name,
                // Un numéro sans agent rejoint la base de celui qui l'appelle ; jamais celui d'un collègue.
                'assigned_to' => $outsideBase ? $contact->assigned_to : $agent->id,
                'assigned_at' => $contact->assigned_at ?? $now,
            ]);
            $this->recognize($contact);
            $contact->save();

            $this->audit->record('campaign.contact-dialed', target: $campaign, metadata: ['phone' => $phone->e164, 'added' => $added, 'outside_base' => $outsideBase], actor: $agent);

            return $contact;
        });
    }

    /** Prochaine échéance de la base de l'agent (relance ou rappel), pour l'afficher quand rien n'est dû. */
    public function nextDueAt(User $agent, Campaign $campaign): ?CarbonImmutable
    {
        $at = DB::table('campaign_contacts')
            ->where('campaign_id', $campaign->id)
            ->where('assigned_to', $agent->id)
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('status', 'pending')->whereNotNull('next_attempt_at'))
                ->orWhere('status', 'callback'))
            ->selectRaw('min(coalesce(next_attempt_at, callback_at)) as due')
            ->value('due');

        return $at === null ? null : CarbonImmutable::parse((string) $at);
    }

    /**
     * Conclure l'appel : tentative et réponses enregistrées (ajout seul), contact mis à jour.
     * Renvoie la tentative créée (contact à jour préchargé).
     *
     * @param  array<mixed>  $answers
     */
    public function finish(
        User $agent,
        Campaign $campaign,
        CampaignContact $contact,
        CallOutcome $outcome,
        array $answers,
        CarbonImmutable $startedAt,
        ?CarbonImmutable $callbackAt,
        ?string $notes,
        ?Ticket $ticket,
    ): CallAttempt {
        return DB::transaction(function () use ($agent, $campaign, $contact, $outcome, $answers, $startedAt, $callbackAt, $notes, $ticket): CallAttempt {
            /** @var CampaignContact $locked */
            $locked = CampaignContact::query()->whereKey($contact->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ContactStatus::InProgress || $locked->reserved_by !== $agent->id) {
                throw ProblemException::callNotReserved();
            }

            $version = $campaign->questionnaireVersion ?? throw ProblemException::campaignNotRunning();
            $clean = $outcome->recordsAnswers()
                ? AnswerValidator::validate($version->toDefinition(), $answers, complete: $outcome === CallOutcome::Completed)
                : [];

            $now = CarbonImmutable::now();
            $attempts = $locked->attempts + 1;

            try {
                $next = ContactLifecycle::after($outcome, $attempts, $campaign->max_attempts, $campaign->retry_delay_minutes, $now, $callbackAt);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['callback_at' => $e->getMessage()]);
            }

            // Heure de début fournie par le navigateur : bornée (jamais dans le futur, 4 h au plus).
            $started = $startedAt->max($now->subHours(self::MAX_CALL_HOURS))->min($now);

            $attempt = CallAttempt::query()->create([
                'campaign_id' => $campaign->id,
                'campaign_contact_id' => $locked->id,
                'agent_id' => $agent->id,
                'questionnaire_version_id' => $version->id,
                'outcome' => $outcome,
                'started_at' => $started,
                'ended_at' => $now,
                'duration_seconds' => (int) $started->diffInSeconds($now, true),
                'callback_at' => $next->callbackAt,
                'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
                'ticket_id' => $ticket?->id,
            ]);

            if ($clean !== []) {
                $attempt->answers()->insert(array_map(fn (string $key) => [
                    'call_attempt_id' => $attempt->id,
                    'question_key' => $key,
                    'value' => json_encode($clean[$key], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                ], array_keys($clean)));
            }

            $locked->forceFill([
                'status' => $next->status,
                'attempts' => $outcome === CallOutcome::Callback ? $locked->attempts : $attempts,
                'next_attempt_at' => $next->nextAttemptAt,
                'callback_at' => $next->callbackAt,
                'callback_by' => $next->status === ContactStatus::Callback ? $agent->id : null,
                'reserved_by' => null,
                'reserved_until' => null,
                'last_outcome' => $outcome->value,
                'last_attempt_at' => $now,
            ]);
            $customer = $this->recognize($locked);
            $locked->save();

            if ($outcome->recordsAnswers() && $customer !== null) {
                $this->profile->record($agent, $customer->id, $version->toDefinition()->profileValues($clean), $attempt);
            }
            // Numéro sans fiche, ou fiche au nom provisoire que l'on peut compléter : en file, après commit.
            $incomplete = $customer === null || ($customer->name_pending && $locked->name !== null);
            if ($incomplete && $outcome !== CallOutcome::WrongNumber) {
                RegisterCalledCustomer::dispatch($attempt->id);
            }

            // L'appel enregistré, avec le contact à jour (identifiant utile pour sortir le PV aussitôt).
            return $attempt->setRelation('contact', $locked);
        });
    }

    /** Rendre un contact sans l'avoir appelé (aucune tentative comptée). */
    public function release(User $agent, CampaignContact $contact): void
    {
        $released = CampaignContact::query()
            ->whereKey($contact->id)
            ->where('status', ContactStatus::InProgress)
            ->where('reserved_by', $agent->id)
            ->update([
                'status' => DB::raw("CASE WHEN callback_at IS NULL THEN 'pending' ELSE 'callback' END"),
                'reserved_by' => null,
                'reserved_until' => null,
                'updated_at' => now(),
            ]);

        if ($released === 0) {
            throw ProblemException::callNotReserved();
        }
    }

    /**
     * Mes rappels à venir sur cette campagne.
     *
     * @return Collection<int, CampaignContact>
     */
    public function callbacks(User $agent, Campaign $campaign): Collection
    {
        return CampaignContact::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', ContactStatus::Callback)
            ->where('assigned_to', $agent->id)
            ->orderBy('callback_at')
            ->limit(50)
            ->get();
    }

    /**
     * Campagne active, dans ses dates et sa plage horaire (fuseau de l'entreprise).
     */
    private function ensureCallable(Campaign $campaign): void
    {
        if ($campaign->status !== CampaignStatus::Active) {
            throw ProblemException::campaignNotRunning();
        }

        // Même règle que l'état affiché sur la fiche de la campagne (CallWindow).
        $local = CarbonImmutable::now((string) $this->settings->get(Setting::Timezone));

        if (! CallWindow::of($campaign, $local)->isOpen()) {
            throw ProblemException::outsideCallWindow(substr($campaign->call_window_start, 0, 5), substr($campaign->call_window_end, 0, 5));
        }
    }

    /**
     * Numéro connu du CRM : son identité est reprise automatiquement (fiche liée, nom de la fiche).
     * La fiche fait foi sur un nom tapé à la main ou venu d'un fichier importé, sauf nom provisoire.
     */
    private function recognize(CampaignContact $contact): ?Customer
    {
        $customer = $contact->customer_id === null
            ? $this->phoneBook->find(PhoneNumber::fromE164($contact->phone))
            : Customer::query()->find($contact->customer_id);

        if ($customer !== null) {
            $contact->customer_id = $customer->id;
            $contact->name = $customer->name_pending ? $contact->name : $customer->name;
        }

        return $customer;
    }
}
