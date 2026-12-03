<?php

/*
 * Régression : une requête anonyme qui n'annonce pas JSON (navigation du navigateur, lien de
 * téléchargement, front en `Referrer-Policy: no-referrer`) recevait une 500 « Route [login] not
 * defined » au lieu d'un 401. L'API n'a pas de page de connexion : elle répond toujours en
 * problem+json.
 */

use App\Models\Team;
use App\Models\Ticket;

/** Requête telle qu'un clic sur un lien la produit : HTML attendu, ni Origin ni Referer. */
function asBrowserNavigation(): void
{
    test()->withoutHeader('Origin')->withoutHeader('Referer')->withHeaders(['Accept' => 'text/html,application/xhtml+xml']);
}

it('répond 401 problem+json à une navigation anonyme, jamais 500', function (string $uri) {
    asBrowserNavigation();

    $response = $this->get($uri);

    $response->assertStatus(401);
    expect($response->headers->get('Content-Type'))->toContain('application/problem+json')
        ->and($response->json('type'))->toEndWith('unauthenticated');
})->with([
    'profil' => '/v1/auth/me',
    'export' => '/v1/ticket-exports/01JZZZZZZZZZZZZZZZZZZZZZZZ/download',
]);

it('une pièce jointe ouverte par lien sans session répond 401, pas 500', function () {
    $ticket = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);
    asBrowserNavigation();

    $this->get("/v1/tickets/{$ticket->ulid}/attachments/01JZZZZZZZZZZZZZZZZZZZZZZZ")->assertStatus(401);
});
