<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Import d'une liste d'appels (traité en file d'attente, avec rapport ligne par ligne).
 *
 * @property int $id
 * @property string $ulid
 * @property int $campaign_id
 * @property int $user_id
 * @property string $original_name
 * @property string $path
 * @property string $status
 * @property int $total_rows
 * @property int $created_count
 * @property int $duplicate_count
 * @property int $invalid_count
 * @property int $recognized_count
 * @property list<array{line: int, reason: string}>|null $errors
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContactImport extends Model
{
    use HasUlids, UsesTimestampTz;

    public const DISK = 'local';

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const FAILED = 'failed';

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
        return ['errors' => 'array', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
