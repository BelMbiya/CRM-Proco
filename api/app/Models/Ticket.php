<?php

namespace App\Models;

use App\Domain\Ticket\States\TicketState;
use App\Domain\Ticket\TicketChannel;
use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStateFactory;
use App\Domain\Ticket\TicketStatus;
use App\Models\Concerns\UsesTimestampTz;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ticket (plainte). Le statut n'est JAMAIS modifié directement : uniquement par
 * TransitionTicket / AssignTicket, qui appliquent la machine à états et tracent l'historique.
 *
 * @property int $id
 * @property string $ulid
 * @property string $reference
 * @property int $customer_id
 * @property int $category_id
 * @property int $team_id
 * @property int|null $assignee_id
 * @property int $created_by
 * @property TicketChannel $channel
 * @property TicketPriority $priority
 * @property TicketStatus $status
 * @property string $subject
 * @property string $description
 * @property int $version
 * @property int $reopened_count
 * @property Carbon $status_changed_at
 * @property Carbon|null $first_response_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $closed_at
 * @property string|null $idempotency_key
 * @property Carbon|null $first_response_due_at
 * @property Carbon|null $first_response_warn_at
 * @property Carbon|null $resolution_due_at
 * @property Carbon|null $resolution_warn_at
 * @property Carbon|null $sla_paused_at
 * @property int $sla_paused_minutes
 * @property Carbon|null $first_response_warned_at
 * @property Carbon|null $first_response_breached_at
 * @property Carbon|null $resolution_warned_at
 * @property Carbon|null $resolution_breached_at
 * @property string|null $idempotency_fingerprint
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer FK non nulle
 * @property-read TicketCategory $category FK non nulle
 * @property-read Team $team FK non nulle
 * @property-read User|null $assignee
 * @property-read User $creator FK non nulle
 */
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, HasUlids, UsesTimestampTz;

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['id', 'idempotency_key', 'idempotency_fingerprint'];

    protected $attributes = [
        'status' => 'new',
        'version' => 1,
        'reopened_count' => 0,
        'assignee_id' => null,
        'first_response_at' => null,
        'resolved_at' => null,
        'closed_at' => null,
        'idempotency_key' => null,
        'idempotency_fingerprint' => null,
        'first_response_due_at' => null,
        'first_response_warn_at' => null,
        'resolution_due_at' => null,
        'resolution_warn_at' => null,
        'sla_paused_at' => null,
        'sla_paused_minutes' => 0,
        'first_response_warned_at' => null,
        'first_response_breached_at' => null,
        'resolution_warned_at' => null,
        'resolution_breached_at' => null,
    ];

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
            'channel' => TicketChannel::class,
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'version' => 'integer',
            'reopened_count' => 'integer',
            'status_changed_at' => 'datetime',
            'first_response_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'first_response_warn_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'resolution_warn_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'sla_paused_minutes' => 'integer',
            'first_response_warned_at' => 'datetime',
            'first_response_breached_at' => 'datetime',
            'resolution_warned_at' => 'datetime',
            'resolution_breached_at' => 'datetime',
        ];
    }

    public function state(): TicketState
    {
        return TicketStateFactory::for($this->status);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<TicketCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<TicketStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class);
    }

    /** @return HasMany<TicketAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class);
    }

    /** @return HasMany<TicketComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    /** @return HasMany<TicketEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class);
    }

    /** @return HasMany<TicketAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }
}
