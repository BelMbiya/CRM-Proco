<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Une sauvegarde (par destination) ou une restauration d'essai. Ajout seul (trigger en base).
 *
 * @property int $id
 * @property string $kind
 * @property string $status
 * @property string|null $disk
 * @property string|null $path
 * @property int|null $size_bytes
 * @property int|null $duration_ms
 * @property string|null $error
 * @property array<string, mixed>|null $details
 * @property Carbon $created_at
 */
class BackupRun extends Model
{
    use UsesTimestampTz;

    public const KIND_BACKUP = 'backup';

    public const KIND_VERIFY = 'verify';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => 'array', 'size_bytes' => 'integer', 'duration_ms' => 'integer', 'created_at' => 'datetime'];
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function record(
        string $kind,
        string $status,
        ?string $disk = null,
        ?string $path = null,
        ?int $sizeBytes = null,
        ?int $durationMs = null,
        ?string $error = null,
        ?array $details = null,
    ): self {
        return self::query()->create([
            'kind' => $kind,
            'status' => $status,
            'disk' => $disk,
            'path' => $path,
            'size_bytes' => $sizeBytes,
            'duration_ms' => $durationMs,
            // Message borné : jamais de trace complète (chemins, configuration) en base.
            'error' => $error === null ? null : mb_substr($error, 0, 500),
            'details' => $details,
        ]);
    }
}
