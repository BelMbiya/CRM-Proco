<?php

namespace App\Models;

use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tracking des statuts : chaque changement, son auteur, son motif et la durée passée dans l'état précédent.
 *
 * @property int $id
 * @property int $ticket_id
 * @property TicketStatus|null $from_status
 * @property TicketStatus $to_status
 * @property TicketTransition|null $transition
 * @property int|null $actor_id
 * @property string|null $reason
 * @property int|null $duration_seconds
 * @property Carbon $created_at
 */
class TicketStatusHistory extends Model
{
    use AppendOnly, UsesTimestampTz;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'from_status' => TicketStatus::class,
            'to_status' => TicketStatus::class,
            'transition' => TicketTransition::class,
            'duration_seconds' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
