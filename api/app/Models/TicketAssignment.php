<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Historique d'assignation : de qui / quelle équipe vers qui / quelle équipe, par qui, pourquoi.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int|null $from_assignee_id
 * @property int|null $to_assignee_id
 * @property int|null $from_team_id
 * @property int|null $to_team_id
 * @property int|null $actor_id
 * @property string|null $reason
 * @property Carbon $created_at
 */
class TicketAssignment extends Model
{
    use AppendOnly, UsesTimestampTz;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function fromAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function toAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_assignee_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function fromTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'from_team_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function toTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'to_team_id');
    }
}
