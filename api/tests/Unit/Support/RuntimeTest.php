<?php

use App\Support\Runtime;

/*
 * Sous Laravel Octane, les workers HTTP sont des processus console : runningInConsole() est vrai.
 * Sans cette distinction, les requêtes web perdraient leurs garde-fous PostgreSQL (statement_timeout
 * de la console = illimité) et le contrôle de configuration de production.
 */

it('profil de base : web pour HTTP, Octane et les tests ; console pour artisan et les files', function (bool $console, bool $tests, bool $octane, string $profile) {
    expect(Runtime::databaseProfile(console: $console, unitTests: $tests, octane: $octane))->toBe($profile);
})->with([
    'php-fpm' => [false, false, false, 'web'],
    'worker Octane' => [true, false, true, 'web'],
    'artisan, file de jobs' => [true, false, false, 'console'],
    'tests' => [true, true, false, 'web'],
]);

it('sert du HTTP : hors console, ou dans un worker Octane', function () {
    expect(Runtime::servesHttp(console: false, octane: false))->toBeTrue()
        ->and(Runtime::servesHttp(console: true, octane: true))->toBeTrue()
        ->and(Runtime::servesHttp(console: true, octane: false))->toBeFalse();
});

it('reconnaît un worker Octane à la variable posée par octane:start', function () {
    $previous = $_SERVER['LARAVEL_OCTANE'] ?? null;

    unset($_SERVER['LARAVEL_OCTANE']);
    putenv('LARAVEL_OCTANE');
    expect(Runtime::isOctane())->toBeFalse();

    $_SERVER['LARAVEL_OCTANE'] = '1';
    expect(Runtime::isOctane())->toBeTrue();

    if ($previous === null) {
        unset($_SERVER['LARAVEL_OCTANE']);
    } else {
        $_SERVER['LARAVEL_OCTANE'] = $previous;
    }
});
