<?php

namespace App\Data\Customers;

use App\Domain\Shared\PhoneNumber;

/**
 * Données d'une fiche client, en création comme en modification partielle :
 *  - `attributes` ne contient que les champs effectivement envoyés (un e-mail à null l'efface) ;
 *  - `phones` à null = numéros inchangés ; sinon liste complète, le premier est le principal.
 */
final readonly class CustomerData
{
    /**
     * @param  array<string, string|null>  $attributes  sous-ensemble de name, email, notes, preferred_language
     * @param  list<PhoneNumber>|null  $phones
     */
    public function __construct(
        public array $attributes,
        public ?array $phones = null,
    ) {}
}
