<?php

namespace App\Models;

use App\Models\Concerns\UsesTimestampTz;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Client (fiche 360°). Les numéros vivent dans customer_phones (unicité globale).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $email
 * @property string|null $notes
 * @property string|null $preferred_language code ISO 639 (liste : paramètre `customer_languages`)
 * @property bool $name_pending nom provisoire (fiche créée après un appel sans nom), à compléter
 * @property int|null $created_by
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasUlids, UsesTimestampTz;

    protected $guarded = ['id', 'ulid', 'name_pending'];

    protected $attributes = ['email' => null, 'notes' => null, 'preferred_language' => null, 'name_pending' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['name_pending' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return Attribute<string|null, string|null> */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    /** @return HasMany<CustomerPhone, $this> */
    public function phones(): HasMany
    {
        return $this->hasMany(CustomerPhone::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /** @return HasOne<CustomerPhone, $this> */
    public function primaryPhone(): HasOne
    {
        return $this->hasOne(CustomerPhone::class)->where('is_primary', true);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
