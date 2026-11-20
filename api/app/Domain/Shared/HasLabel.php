<?php

namespace App\Domain\Shared;

/**
 * Énumération métier dotée d'un libellé lisible (français) pour l'interface et les exports.
 */
interface HasLabel
{
    public function label(): string;
}
