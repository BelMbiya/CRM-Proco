<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Commentaire public (échange avec le client) ou note interne (équipe uniquement).
 * Ajout seul : une correction se fait par un nouveau commentaire, l'historique reste intact.
 *
 * @property int $id
 * @property string $ulid
 * @property int $ticket_id
 * @property int $author_id
 * @property string $body
 * @property bool $is_internal
 * @property Carbon $created_at
 * @property-read User $author FK non nulle
 */
class TicketComment extends Model
{
    use AppendOnly, HasUlids, UsesTimestampTz;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_internal' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
