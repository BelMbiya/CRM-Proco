<?php

namespace App\Domain\Shared;

use App\Domain\Shared\Exceptions\InvalidPhoneNumber;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Value Object : numéro de téléphone valide, normalisé au format international E.164.
 * Un numéro invalide ne peut pas exister dans le domaine (validation à la construction).
 *
 * « 0812345678 », « +243 81 234 56 78 » et « 00243812345678 » désignent le même numéro :
 * une seule représentation stockée, donc une recherche exacte et une unicité fiables.
 */
final readonly class PhoneNumber
{
    private const ALLOWED = '/^[0-9+()\s.\-]{3,30}$/';

    private function __construct(public string $e164) {}

    /**
     * @param  string  $defaultRegion  pays utilisé pour une saisie nationale (code ISO, ex. « CD »)
     *
     * @throws InvalidPhoneNumber
     */
    public static function parse(string $input, string $defaultRegion): self
    {
        $input = trim($input);

        // Seuls chiffres, « + », espaces et séparateurs usuels : tout autre texte est refusé.
        if (preg_match(self::ALLOWED, $input) !== 1) {
            throw InvalidPhoneNumber::for($input);
        }

        if (str_starts_with($input, '00')) {
            $input = '+'.substr($input, 2);
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($input, $defaultRegion);
        } catch (NumberParseException) {
            throw InvalidPhoneNumber::for($input);
        }

        if (! $util->isValidNumber($number)) {
            throw InvalidPhoneNumber::for($input);
        }

        return new self($util->format($number, PhoneNumberFormat::E164));
    }

    public static function fromE164(string $e164): self
    {
        return new self($e164);
    }

    public function international(): string
    {
        $util = PhoneNumberUtil::getInstance();

        return $util->format($util->parse($this->e164), PhoneNumberFormat::INTERNATIONAL);
    }

    public function equals(self $other): bool
    {
        return $this->e164 === $other->e164;
    }
}
