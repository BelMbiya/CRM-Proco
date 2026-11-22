<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Équipe = file de traitement des tickets.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property int|null $supervisor_id
 * @property bool $is_active
 * @property int|null $open_tickets_count
 */
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory, HasUlids, UsesTimestampTz;

    protected $guarded = ['id', 'ulid'];

    protected $attributes = ['is_active' => true, 'supervisor_id' => null];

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
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<User, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Catégories proposées aux agents de l'équipe (US-3.1).
     *
     * @return BelongsToMany<TicketCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(TicketCategory::class, 'team_ticket_category');
    }
}
