<?php

namespace App\Exceptions;

use LogicException;

/**
 * Levée lorsqu'on tente de modifier ou supprimer un enregistrement en ajout seul (audit, historique).
 */
final class ImmutableRecordException extends LogicException
{
    public static function for(string $model): self
    {
        return new self("Les enregistrements [{$model}] sont en ajout seul : modification et suppression interdites.");
    }
}
