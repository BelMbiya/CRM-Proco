<?php

namespace App\Models;

use App\Domain\Campaign\CallOutcome;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tentative d'appel (ajout seul) : qui, quand, combien de temps, quelle issue, quelles réponses.
 *
 * @property int $id
 * @property string $ulid
 * @property int $campaign_id
 * @property int $campaign_contact_id
 * @property int $agent_id
 * @property int $questionnaire_version_id
 * @property CallOutcome $outcome
 * @property Carbon $started_at
 * @property Carbon $ended_at
 * @property int $duration_seconds
 * @property Carbon|null $callback_at
 * @property string|null $notes
 * @property int|null $ticket_id
 * @property Carbon $created_at
 * @property-read CampaignContact $contact
 * @property-read User $agent
 * @property-read QuestionnaireVersion $questionnaireVersion
 * @property-read Ticket|null $ticket
 * @property-read Collection<int, CallAnswer> $answers
 */
class CallAttempt extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'outcome' => CallOutcome::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'callback_at' => 'datetime',
            'duration_seconds' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return HasMany<CallAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(CallAnswer::class);
    }

    /** @return BelongsTo<CampaignContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(CampaignContact::class, 'campaign_contact_id');
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return BelongsTo<QuestionnaireVersion, $this> */
    public function questionnaireVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireVersion::class);
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * Réponses sous forme « clé → valeur » (relation `answers` préchargée).
     *
     * @return array<string, mixed>
     */
    public function answerMap(): array
    {
        $map = [];
        foreach ($this->answers as $answer) {
            $map[$answer->question_key] = $answer->value;
        }

        return $map;
    }
}
