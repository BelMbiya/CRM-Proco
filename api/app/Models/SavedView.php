<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vue sauvegardée de la file : uniquement des filtres (jamais de droits).
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property int|null $team_id null = personnelle ; sinon partagée à cette équipe
 * @property string $name
 * @property string $query paramètres d'URL de la file (liste blanche)
 */
class SavedView extends Model
{
    use HasUlids, UsesTimestampTz;

    public const MAX_PER_USER = 30;

    /** Paramètres de la file autorisés (cf. filtres du front). */
    public const PARAMETERS = ['status', 'assignee', 'priority', 'team', 'category', 'customer', 'q'];

    protected $guarded = ['id', 'ulid'];

    protected $attributes = ['team_id' => null];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
