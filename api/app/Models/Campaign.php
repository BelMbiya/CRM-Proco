<?php

namespace App\Models;

use App\Domain\Campaign\CampaignStatus;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Campagne d'appels sortants (US-3.3).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $sponsor
 * @property string|null $period_label
 * @property string|null $description
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property int|null $questionnaire_version_id
 * @property CampaignStatus $status
 * @property int $max_attempts
 * @property int $retry_delay_minutes
 * @property string $call_window_start
 * @property string $call_window_end
 * @property int $version
 * @property int $created_by
 * @property Carbon|null $activated_at
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Campaign extends Model
{
    use HasUlids, UsesTimestampTz;

    protected $guarded = ['id', 'ulid', 'status', 'version'];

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
            'status' => CampaignStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'max_attempts' => 'integer',
            'retry_delay_minutes' => 'integer',
            'version' => 'integer',
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<QuestionnaireVersion, $this> */
    public function questionnaireVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireVersion::class);
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class);
    }

    /** @return HasMany<CampaignContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CampaignContact::class);
    }

    /** @return HasMany<ContactImport, $this> */
    public function imports(): HasMany
    {
        return $this->hasMany(ContactImport::class);
    }

    /**
     * Tentatives d'appel (route `{attempt}`, liaison limitée à la campagne).
     *
     * @return HasMany<CallAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(CallAttempt::class);
    }

    /** @return HasMany<CampaignExport, $this> */
    public function exports(): HasMany
    {
        return $this->hasMany(CampaignExport::class);
    }
}
