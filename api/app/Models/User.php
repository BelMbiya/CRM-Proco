<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\UsesTimestampTz;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * Clé interne : `id` (entier, jamais exposé). Identifiant public : `ulid`.
 *
 * @property int $id
 * @property string $ulid
 * @property string $username
 * @property int|null $team_id
 * @property bool $must_change_password mot de passe temporaire : changement exigé à la prochaine connexion
 * @property Carbon|null $temporary_password_expires_at fin de validité du mot de passe temporaire
 * @property array<string, bool>|null $notification_preferences
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property bool $is_active
 * @property Carbon|null $locked_until
 * @property string|null $two_factor_secret
 * @property array<int, string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_timestep
 * @property Carbon|null $password_changed_at
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 */
#[Fillable(['username', 'name', 'email', 'password', 'is_active', 'team_id'])]
#[Hidden(['id', 'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasUlids, Notifiable, UsesTimestampTz;

    protected string $guard_name = 'web';

    /**
     * Valeurs par défaut explicites : un modèle neuf (non relu en base) expose les mêmes
     * attributs qu'un modèle chargé — requis par le mode strict d'Eloquent.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'locked_until' => null,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'two_factor_last_timestep' => null,
        'password_changed_at' => null,
        'last_login_at' => null,
        'last_login_ip' => null,
        'team_id' => null,
        'must_change_password' => false,
        'temporary_password_expires_at' => null,
        'notification_preferences' => null,
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notification_preferences' => 'array',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'temporary_password_expires_at' => 'datetime',
            'locked_until' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_timestep' => 'integer',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * E-mail toujours normalisé (minuscules, sans espaces) : unicité fiable et pas de doublon par casse.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => mb_strtolower(trim($value)),
        );
    }

    /**
     * Username normalisé en minuscules (contrainte CHECK en base : ^[a-z][a-z0-9._-]{2,29}$).
     *
     * @return Attribute<string, string>
     */
    protected function username(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => mb_strtolower(trim($value)),
        );
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function requiresTwoFactor(): bool
    {
        return $this->getRoleNames()->contains(
            fn (string $name) => Role::tryFrom($name)?->requiresTwoFactor() === true,
        );
    }

    /**
     * Rang hiérarchique le plus élevé parmi les rôles de l'utilisateur (0 si aucun).
     */
    public function highestRoleRank(): int
    {
        return (int) $this->getRoleNames()
            ->map(fn (string $name) => Role::tryFrom($name)?->rank() ?? 0)
            ->max();
    }

    /**
     * Noms des permissions effectives (via les rôles), triés.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        /** @var list<string> */
        return $this->getAllPermissions()->pluck('name')->sort()->values()->all();
    }

    public function hasPendingInvitation(): bool
    {
        return $this->password === null;
    }

    /**
     * Canal privé des notifications temps réel (cf. routes/channels.php : users.{ulid}).
     */
    public function receivesBroadcastNotificationsOn(): string
    {
        return 'users.'.$this->ulid;
    }

    /**
     * Préférence de notification (activée par défaut tant que l'utilisateur ne l'a pas refusée).
     */
    public function prefers(string $preference): bool
    {
        return (bool) ($this->notification_preferences[$preference] ?? true);
    }

    /**
     * Invitation en attente (au plus une, garanti par un index unique partiel).
     *
     * @return HasOne<UserInvitation, $this>
     */
    public function pendingInvitation(): HasOne
    {
        return $this->hasOne(UserInvitation::class)->whereNull('accepted_at')->latestOfMany();
    }

    /**
     * @return HasMany<UserInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    /**
     * Équipe (file de traitement) de l'utilisateur.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
