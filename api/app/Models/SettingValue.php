<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Ligne de la table `settings` (accès via App\Contracts\SettingsRepository, jamais directement).
 *
 * @property string $key
 * @property mixed $value
 * @property int|null $updated_by
 * @property Carbon $updated_at
 */
class SettingValue extends Model
{
    use UsesTimestampTz;

    public const CREATED_AT = null;

    protected $table = 'settings';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json', 'updated_at' => 'datetime'];
    }
}
