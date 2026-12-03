<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Questionnaire d'appel (US-3.2) : un nom, un brouillon modifiable, des versions publiées figées.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $description
 * @property int $created_by
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read QuestionnaireVersion|null $draft
 * @property-read QuestionnaireVersion|null $published
 */
class Questionnaire extends Model
{
    use HasUlids, UsesTimestampTz;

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
        return ['archived_at' => 'datetime'];
    }

    /** @return HasMany<QuestionnaireVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(QuestionnaireVersion::class);
    }

    /** @return HasOne<QuestionnaireVersion, $this> */
    public function draft(): HasOne
    {
        return $this->hasOne(QuestionnaireVersion::class)->where('status', QuestionnaireVersion::DRAFT);
    }

    /**
     * Dernière version publiée.
     *
     * @return HasOne<QuestionnaireVersion, $this>
     */
    public function published(): HasOne
    {
        return $this->hasOne(QuestionnaireVersion::class)->ofMany(['number' => 'max'], fn ($query) => $query->where('status', QuestionnaireVersion::PUBLISHED));
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
