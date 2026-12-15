<?php

namespace App\Models;

use App\Models\Concerns\TracksBackgroundWork;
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
 * @property 'file'|'customers' $source Fichier importé, ou sélection de clients du CRM (US-B4)
 * @property string $original_name
 * @property string|null $path
 * @property array{language?: string, ticket_category?: string, ticket_open?: bool, ticket_from?: string, ticket_to?: string, created_from?: string, created_to?: string}|null $filters
 * @property array{mode: 'none'|'agent'|'distribute', agents: list<int>}|null $assignment
 * @property list<array{agent_id: string, name: string, count: int}>|null $assigned
 * @property int $unassigned_count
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
    use HasUlids, TracksBackgroundWork, UsesTimestampTz;

    public const DISK = 'local';

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const SOURCE_FILE = 'file';

    public const SOURCE_CUSTOMERS = 'customers';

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
            'errors' => 'array',
            'filters' => 'array',
            'assignment' => 'array',
            'assigned' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return array<string, mixed> */
    public static function failureAttributes(string $reason): array
    {
        return [
            'status' => self::FAILED,
            'errors' => json_encode([['line' => 0, 'reason' => $reason]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'finished_at' => now(),
        ];
    }
}
