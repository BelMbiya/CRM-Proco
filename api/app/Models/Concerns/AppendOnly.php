<?php

namespace App\Models\Concerns;

use App\Exceptions\ImmutableRecordException;

/**
 * Enregistrement en ajout seul : toute modification ou suppression lève une exception côté
 * application (en complément du trigger PostgreSQL qui l'interdit côté base).
 */
trait AppendOnly
{
    protected static function bootAppendOnly(): void
    {
        static::updating(fn () => throw ImmutableRecordException::for(static::class));
        static::deleting(fn () => throw ImmutableRecordException::for(static::class));
    }
}
