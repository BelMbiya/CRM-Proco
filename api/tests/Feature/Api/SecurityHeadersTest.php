<?php

/*
 * US-0.0 / US-0.11 — En-têtes de sécurité et CORS.
 */

use Tests\TestCase;

dataset('responses', [
    'succès' => ['/up', 'get'],
    'erreur 404' => ['/v1/route-inexistante', 'getJson'],
    'erreur 401' => ['/v1/auth/me', 'getJson'],
]);

it('pose les en-têtes de sécurité sur chaque type de réponse', function (string $uri, string $method) {
    $response = $this->{$method}($uri);

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'none'")
        ->toContain("frame-ancestors 'none'");

    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()');
})->with('responses');

it('interdit la mise en cache des réponses de l\'API', function () {
    $response = $this->getJson('/v1/auth/me');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('n\'envoie pas HSTS hors production', function () {
    $this->getJson('/v1/auth/me')->assertHeaderMissing('Strict-Transport-Security');
});

it('envoie HSTS en production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->getJson('/v1/auth/me')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('autorise le front configuré en CORS avec les cookies', function () {
    $this->call('OPTIONS', '/v1/auth/login', server: [
        'HTTP_ORIGIN' => TestCase::FRONTEND_ORIGIN,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ])
        ->assertHeader('Access-Control-Allow-Origin', TestCase::FRONTEND_ORIGIN)
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
});

it('refuse une origine non autorisée en CORS', function () {
    $response = $this->call('OPTIONS', '/v1/auth/login', server: [
        'HTTP_ORIGIN' => 'https://site-malveillant.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    // Avec une origine unique autorisée, l'en-tête annonce toujours celle-ci :
    // le navigateur rejette toute autre origine. Il ne doit jamais refléter l'attaquant ni valoir « * ».
    expect($response->headers->get('Access-Control-Allow-Origin'))
        ->not->toBe('https://site-malveillant.example')
        ->not->toBe('*');
});
