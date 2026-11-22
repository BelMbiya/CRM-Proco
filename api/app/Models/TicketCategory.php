<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Database\Factories\TicketCategoryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie de plainte (Composite à deux niveaux : catégorie → sous-catégories).
 * Jamais supprimée une fois utilisée : désactivée, l'historique reste lisible.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $parent_id
 * @property string $name
 * @property int $position
 * @property bool $is_active
 * @property int|null $tickets_count
 */
class TicketCategory extends Model
{
    /** @use HasFactory<TicketCategoryFactory> */
    use HasFactory, HasUlids, UsesTimestampTz;

    protected $guarded = ['id', 'ulid'];

    protected $attributes = ['is_active' => true, 'position' => 0, 'parent_id' => null];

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
        return ['is_active' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<TicketCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<TicketCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'category_id');
    }

    /**
     * Équipes auxquelles la catégorie est rattachée (rattachement PROPRE ; l'héritage du parent
     * est calculé par CategoryAvailability).
     *
     * @return BelongsToMany<Team, $this>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_ticket_category');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }
}
