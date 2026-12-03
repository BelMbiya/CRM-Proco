<?php

use App\Domain\Shared\Exceptions\InvalidPhoneNumber;
use App\Domain\Shared\PhoneNumber;

it('normalise les saisies courantes au format international E.164', function (string $input) {
    expect(PhoneNumber::parse($input, 'CD')->e164)->toBe('+243812345678');
})->with([
    'national' => '0812345678',
    'national avec espaces' => '081 234 56 78',
    'international' => '+243812345678',
    'international espacé' => '+243 81 234 56 78',
    'préfixe 00' => '00243812345678',
    'tirets et points' => '081-234.56.78',
]);

it('accepte un numéro étranger saisi au format international', function () {
    expect(PhoneNumber::parse('+33 6 12 34 56 78', 'CD')->e164)->toBe('+33612345678');
});

it('fournit un affichage lisible', function () {
    expect(PhoneNumber::parse('0812345678', 'CD')->international())->toBe('+243 812 345 678');
});

it('🛡️ refuse un numéro invalide', function (string $input) {
    PhoneNumber::parse($input, 'CD');
})->with(['', '123', 'abcdef', '+999 1234', str_repeat('9', 30), '0812345678; DROP TABLE']) // texte parasite
    ->throws(InvalidPhoneNumber::class);

it('reconnaît deux saisies différentes du même numéro', function () {
    expect(PhoneNumber::parse('0812345678', 'CD')->equals(PhoneNumber::parse('+243 81 234 56 78', 'CD')))->toBeTrue();
});
