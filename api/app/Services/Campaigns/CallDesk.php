<?php

namespace App\Services\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\AnswerValidator;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CallWindow;
use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\ContactLifecycle;
use App\Domain\Campaign\ContactStatus;
use App\Domain\Campaign\ProfileField;
use App\Domain\Shared\PhoneNumber;
use App\Enums\Setting;
use App\Exceptions\Http\ProblemException;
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
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Poste d'appel (US-3.5) — Facade sur la file d'appels d'une campagne.
 *
 * Concurrence : « appel suivant » réserve UN contact par une requête `FOR UPDATE SKIP LOCKED`
 * (deux agents simultanés ne reçoivent jamais le même numéro) ; la réservation est un BAIL de
 * 30 min, libéré d'office si l'agent disparaît. Conclure un appel exige de détenir la réservation
 * (sinon 409) : pas de double enregistrement, pas d'écriture sur l'appel d'un collègue.
 */
class CallDesk
{
    public const LEASE_MINUTES = 30;

    /** Un rappel attribué à un agent absent revient à l'équipe après ce délai. */
    public const CALLBACK_GRACE_HOURS = 2;

    /** Durée d'appel plausible : au-delà, l'heure de début envoyée par le navigateur est bornée. */
    private const MAX_CALL_HOURS = 4;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CustomerPhoneBook $phoneBook,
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
                WHERE campaign_id = :campaign AND (
                       (status = 'callback' AND callback_at <= :now1 AND (callback_by IS NULL OR callback_by = :agent))
                    OR (status = 'callback' AND callback_at <= :grace)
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
                'grace' => $now->subHours(self::CALLBACK_GRACE_HOURS),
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

    /** Prochaine échéance de la file (relance ou rappel de l'agent), pour l'afficher quand elle est vide. */
    public function nextDueAt(User $agent, Campaign $campaign): ?CarbonImmutable
    {
        $at = DB::table('campaign_contacts')
            ->where('campaign_id', $campaign->id)
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('status', 'pending')->whereNotNull('next_attempt_at'))
                ->orWhere(fn ($q) => $q->where('status', 'callback')->where('callback_by', $agent->id)))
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
            $this->recognize($locked);
            $locked->save();

            if ($outcome->recordsAnswers() && $locked->customer_id !== null) {
                $this->recordProfile($agent, $locked->customer_id, $version->toDefinition()->profileValues($clean), $attempt);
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
            ->where('callback_by', $agent->id)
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

    /** Client existant reconnu par son numéro (il a pu être créé depuis l'import). */
    /**
     * Reporte sur la fiche client ce que le client vient de dire (US-3.9) : le dernier appel
     * l'emporte. Seuls les champs en liste blanche (ProfileField) sont écrits ; rien n'est écrit,
     * ni audité, si la valeur ne change pas. Verrou de la seule ligne client, dans la transaction
     * de l'appel (courte) : une modification concurrente de la fiche est sérialisée, jamais perdue.
     *
     * @param  array<string, string>  $values  champ => valeur
     */
    private function recordProfile(User $agent, int $customerId, array $values, CallAttempt $attempt): void
    {
        $allowed = array_intersect_key($values, array_flip(array_column(ProfileField::cases(), 'value')));
        if ($allowed === []) {
            return;
        }

        /** @var Customer $customer */
        $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
        $before = [];
        $after = [];

        foreach ($allowed as $field => $value) {
            $customer->setAttribute($field, $value);
            if ($customer->isDirty($field)) {
                $before[$field] = $customer->getOriginal($field);
                $after[$field] = $value;
            }
        }

        if ($after === []) {
            return;
        }

        $customer->save();
        $this->audit->record('customer.language-recorded', target: $customer, changes: ['before' => $before, 'after' => $after], metadata: ['call' => $attempt->ulid], actor: $agent);
    }

    private function recognize(CampaignContact $contact): void
    {
        if ($contact->customer_id === null) {
            $contact->customer_id = $this->phoneBook->find(PhoneNumber::fromE164($contact->phone))?->id;
        }
    }
}
