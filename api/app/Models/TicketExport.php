<?php

namespace App\Models;

use App\Models\Concerns\TracksBackgroundWork;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Demande d'export Excel de la file. Cycle : pending → processing → ready | failed.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property array<string, string> $filters
 * @property string|null $sort
 * @property string $status
 * @property int|null $row_count
 * @property string|null $path
 * @property string|null $error
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user FK non nulle
 */
class TicketExport extends Model
{
    use HasUlids, TracksBackgroundWork, UsesTimestampTz;

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const DISK = 'local';

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['id', 'path'];

    protected $attributes = ['status' => self::PENDING, 'row_count' => null, 'path' => null, 'error' => null, 'sort' => null];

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
