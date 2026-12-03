<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Événement de ticket hors statuts / assignations / commentaires : reclassification, alerte SLA.
 * Ajout seul (trigger + trait).
 *
 * @property int $id
 * @property int $ticket_id
 * @property string $type updated | sla_warning | sla_breach
 * @property int|null $actor_id null = système (escalade automatique)
 * @property array<string, mixed> $data
 * @property Carbon $created_at
 * @property-read User|null $actor
 */
class TicketEvent extends Model
{
    use AppendOnly, UsesTimestampTz;

    public const UPDATED = 'updated';

    public const SLA_WARNING = 'sla_warning';

    public const SLA_BREACH = 'sla_breach';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
