<?php

/*
 * US-0.0 — Contrat d'API : toute erreur suit RFC 9457 (application/problem+json).
 */

use Illuminate\Support\Facades\Route;

function registerProbeRoutes(): void
{
    Route::middleware('api')->prefix('v1/_probe')->group(function () {
        Route::get('boom', fn () => throw new RuntimeException('Fuite C:\\secret\\path.php ligne 42'));
        Route::get('forbidden', fn () => abort(403));
        Route::get('conflict', fn () => abort(409, 'Ressource modifiée.'));
    });
}

it('renvoie un 404 au format problem+json pour une route inconnue', function () {
    $response = $this->getJson('/v1/route-inexistante');

    $response->assertStatus(404)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonStructure(['type', 'title', 'status'])
        ->assertJsonPath('status', 404);
});

it('renvoie un 401 au format problem+json sans session', function () {
    $this->getJson('/v1/auth/me')
        ->assertStatus(401)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 401)
        ->assertJsonPath('type', 'https://crm.local/problems/unauthenticated');
});

it('renvoie un 422 avec les erreurs par champ', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonPath('type', 'https://crm.local/problems/validation')
        ->assertJsonStructure(['errors' => ['login', 'password']]);
});

it('renvoie un 403 au format problem+json', function () {
    registerProbeRoutes();

    $this->getJson('/v1/_probe/forbidden')
        ->assertStatus(403)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 403);
});

it('conserve le message métier des erreurs HTTP explicites', function () {
    registerProbeRoutes();

    $this->getJson('/v1/_probe/conflict')
        ->assertStatus(409)
        ->assertJsonPath('detail', 'Ressource modifiée.');
});

it('ne divulgue aucun détail technique sur une erreur 500 hors debug', function () {
    config(['app.debug' => false]);
    registerProbeRoutes();

    $response = $this->getJson('/v1/_probe/boom');

    $response->assertStatus(500)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 500);

    expect($response->getContent())
        ->not->toContain('secret')
        ->not->toContain('RuntimeException')
        ->not->toContain('trace')
        ->not->toContain('.php');
});
