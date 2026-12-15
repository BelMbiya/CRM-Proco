<?php

namespace App\Services\Backups;

use RuntimeException;

/**
 * Garde-fou : la restauration d'essai ne vise JAMAIS une autre base qu'une base jetable dédiée.
 */
final class UnsafeRestoreTarget extends RuntimeException
{
    public static function named(string $name): self
    {
        return new self(sprintf('Base cible refusée pour une restauration d\'essai : « %s ».', mb_substr($name, 0, 80)));
    }
}
