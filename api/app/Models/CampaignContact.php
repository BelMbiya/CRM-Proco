<?php

namespace App\Models;

use App\Domain\Campaign\ContactStatus;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Contact d'une liste d'appels (un numéro par campagne).
 *
 * @property int $id
 * @property string $ulid
 * @property int $campaign_id
 * @property string $phone
 * @property string|null $name
 * @property int|null $customer_id
 * @property int|null $import_id
 * @property int|null $assigned_to Agent dont c'est la base (null : non attribué, personne ne l'appelle)
 * @property Carbon|null $assigned_at
 * @property ContactStatus $status
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property int|null $reserved_by
 * @property Carbon|null $reserved_until
 * @property Carbon|null $callback_at
 * @property int|null $callback_by
 * @property string|null $last_outcome
 * @property Carbon|null $last_attempt_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer|null $customer
 */
class CampaignContact extends Model
{
    use HasUlids, UsesTimestampTz;

    protected $guarded = ['id', 'ulid'];

    protected $attributes = ['status' => 'pending', 'attempts' => 0];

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
            'status' => ContactStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'assigned_at' => 'datetime',
            'reserved_until' => 'datetime',
            'callback_at' => 'datetime',
            'last_attempt_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<CallAttempt, $this> */
    public function attemptsLog(): HasMany
    {
        return $this->hasMany(CallAttempt::class);
    }

    /** Nom à afficher et à lire : celui de la fiche s'il est réel, sinon celui du contact (null : inconnu). */
    public function displayName(): ?string
    {
        $customer = $this->customer;

        return $customer !== null && ! $customer->name_pending ? $customer->name : $this->name;
    }
}
