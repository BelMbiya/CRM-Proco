<?php

namespace App\Services\Users;

/**
 * Mot de passe temporaire lisible et dicté sans erreur : 4 groupes de 4 caractères séparés par
 * des tirets (« Kx7m-Pq2r-… »), tirés par le générateur cryptographique du système.
 * Alphabet sans caractères ambigus (0/O, 1/l/I) : 54 symboles, soit ≈ 92 bits d'entropie.
 */
final class TemporaryPasswordGenerator
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    private const GROUPS = 4;

    private const GROUP_LENGTH = 4;

    public function generate(): string
    {
        $last = strlen(self::ALPHABET) - 1;
        $groups = [];

        for ($group = 0; $group < self::GROUPS; $group++) {
            $chunk = '';
            for ($i = 0; $i < self::GROUP_LENGTH; $i++) {
                $chunk .= self::ALPHABET[random_int(0, $last)];
            }
            $groups[] = $chunk;
        }

        return implode('-', $groups);
    }
}
