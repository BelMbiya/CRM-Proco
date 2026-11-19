<?php

use App\Rules\PasswordPolicy;

/*
 * US-0.10 (API) — Messages en français, complets.
 */

it('utilise le français par défaut', function () {
    expect(app()->getLocale())->toBe('fr');
});

it('renvoie les erreurs de validation en français, avec des noms de champs lisibles', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertJsonPath('errors.login.0', 'Le champ identifiant de connexion est obligatoire.')
        ->assertJsonPath('errors.password.0', 'Le champ mot de passe est obligatoire.');
});

it('traduit les règles de mot de passe', function () {
    $validator = validator(
        ['password' => 'court', 'password_confirmation' => 'court'],
        ['password' => PasswordPolicy::rules('Awa Diallo', 'awa@proco.test')],
    );

    expect($validator->errors()->first('password'))->toBe('Le champ mot de passe doit contenir au moins 12 caractères.');
});

it('traduit chaque règle de Laravel (aucun message anglais possible)', function (string $file) {
    $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
    $french = require lang_path("fr/{$file}.php");

    $keys = fn (array $lines, string $prefix = '') => collect($lines)->flatMap(
        fn ($value, $key) => is_array($value) && ! in_array($key, ['custom', 'attributes'], true)
            ? collect($value)->keys()->map(fn ($sub) => "{$prefix}{$key}.{$sub}")
            : ["{$prefix}{$key}"],
    )->sort()->values()->all();

    expect(array_values(array_diff($keys($english), $keys($french))))->toBe([]);
})->with(['validation', 'auth', 'passwords', 'pagination']);
