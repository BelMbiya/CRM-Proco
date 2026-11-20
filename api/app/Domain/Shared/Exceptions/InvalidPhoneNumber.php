<?php

namespace App\Domain\Shared\Exceptions;

use InvalidArgumentException;

final class InvalidPhoneNumber extends InvalidArgumentException
{
    public static function for(string $input): self
    {
        return new self('Numéro de téléphone invalide.');
    }
}
