<?php

/*
 * Limites de débit : chaque route limitée a SON compteur. Sans préfixe, `throttle:N,1` partage un
 * seul compteur par utilisateur entre toutes les routes (une recherche épuiserait la limite d'export).
 */

use Illuminate\Routing\Route as RouteInstance;
use Illuminate\Support\Facades\Route;

/** @return array<string, string> « throttle:… » par route */
function numericThrottles(): array
{
    $found = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RouteInstance $route */
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && preg_match('/^throttle:\d/', $middleware) === 1) {
                $found[implode('|', $route->methods()).' '.$route->uri()] = $middleware;
            }
        }
    }

    return $found;
}

it('chaque limite chiffrée porte un préfixe (compteur propre)', function () {
    $throttles = numericThrottles();

    expect($throttles)->not->toBeEmpty()
        ->and(array_filter($throttles, fn (string $throttle) => preg_match('/^throttle:\d+,\d+,[a-z-]+$/', $throttle) !== 1))->toBe([]);
});

it('un même préfixe a toujours la même limite', function () {
    $limits = [];
    foreach (numericThrottles() as $throttle) {
        [$limit, $minutes, $prefix] = [...explode(',', substr($throttle, 9)), '', ''];
        $limits[$prefix][] = "{$limit}/{$minutes}";
    }

    expect(array_filter($limits, fn (array $values) => count(array_unique($values)) > 1))->toBe([]);
});

it('les recherches d\'un agent n\'épuisent pas une limite plus basse', function () {
    $supervisor = userWithRole('supervisor');
    enableTwoFactor($supervisor);
    $this->actingAs($supervisor, 'web');

    foreach (range(1, 35) as $ignored) {
        $this->postJson('/v1/customers/lookup', ['phone' => '0812345678'])->assertOk();
    }

    $this->postJson('/v1/campaigns/01m869xvtsebh2pzg9fs6q3466/calls/dial', ['phone' => '0812345678'])->assertNotFound(); // 30/min
    $this->postJson('/v1/campaigns/01m869xvtsebh2pzg9fs6q3466/exports')->assertNotFound(); // 10/min
    $this->getJson('/v1/dashboard')->assertOk(); // 60/min
});

it('🛡️ chaque limite reste appliquée, par utilisateur', function () {
    $supervisor = userWithRole('supervisor');
    enableTwoFactor($supervisor);
    $this->actingAs($supervisor, 'web');
    $export = fn () => $this->postJson('/v1/ticket-exports');

    foreach (range(1, 10) as $ignored) {
        expect($export()->status())->not->toBe(429);
    }
    $export()->assertTooManyRequests();

    // Un autre utilisateur n'est pas pénalisé.
    $other = userWithRole('supervisor');
    enableTwoFactor($other);
    test()->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($other, 'web');
    expect($export()->status())->not->toBe(429);
});
