<?php

namespace App\Models;

use App\Models\Concerns\TracksBackgroundWork;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Export Excel des résultats d'une campagne (même cycle que les exports de tickets).
 *
 * @property int $id
 * @property string $ulid
 * @property int $campaign_id
 * @property int $user_id
 * @property array{from?: string|null, to?: string|null, agent?: string|null, outcome?: string|null} $filters
 * @property string $status
 * @property int|null $row_count
 * @property string|null $path
 * @property string|null $error
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Campaign $campaign
 * @property-read User $user
 */
class CampaignExport extends Model
{
    use HasUlids, TracksBackgroundWork, UsesTimestampTz;

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const DISK = 'local';

    /** Durée de vie d'un fichier : au-delà, il est supprimé (données personnelles). */
    public const TTL_HOURS = 24;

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
        return ['filters' => 'array', 'row_count' => 'integer', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDownloadable(): bool
    {
        return $this->status === self::READY && $this->path !== null && $this->expires_at->isFuture();
    }

    /** @return array<string, mixed> */
    public static function failureAttributes(string $reason): array
    {
        return ['status' => self::FAILED, 'error' => $reason];
    }
}
