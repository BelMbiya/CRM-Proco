<?php

/*
 * US-0.11 — Durcissement.
 */

use App\Support\ProductionReadiness;

/**
 * Configuration de production conforme ; chaque test en dégrade un point.
 */
function productionReadyConfig(): void
{
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'app.url' => 'https://api.crm.proco.com',
        'crm.frontend_url' => 'https://crm.proco.com',
        'session.secure' => true,
        'session.http_only' => true,
        'session.same_site' => 'lax',
        'session.encrypt' => true,
        'cors.allowed_origins' => ['https://crm.proco.com'],
        'hashing.driver' => 'argon2id',
        'mail.default' => 'smtp',
    ]);
}

// --- Contrôle de configuration --------------------------------------------------

it('valide une configuration de production conforme', function () {
    productionReadyConfig();

    expect(app(ProductionReadiness::class)->violations())->toBe([]);
});

it('🛡️ détecte chaque configuration dangereuse', function (array $override, string $expected) {
    productionReadyConfig();
    config($override);

    expect(implode("\n", app(ProductionReadiness::class)->violations()))->toContain($expected);
})->with([
    'debug actif' => [['app.debug' => true], 'APP_DEBUG'],
    'clé absente' => [['app.key' => ''], 'APP_KEY'],
    'cookie non sécurisé' => [['session.secure' => false], 'SESSION_SECURE_COOKIE'],
    'cookie lisible en JavaScript' => [['session.http_only' => false], 'SESSION_HTTP_ONLY'],
    'SameSite désactivé' => [['session.same_site' => 'none'], 'SESSION_SAME_SITE'],
    'session non chiffrée' => [['session.encrypt' => false], 'SESSION_ENCRYPT'],
    'API en HTTP' => [['app.url' => 'http://api.crm.proco.com'], 'APP_URL'],
    'front en HTTP' => [['crm.frontend_url' => 'http://crm.proco.com'], 'FRONTEND_URL'],
    'CORS joker' => [['cors.allowed_origins' => ['*']], 'CORS'],
    'CORS en HTTP' => [['cors.allowed_origins' => ['http://crm.proco.com']], 'CORS'],
    'hash faible' => [['hashing.driver' => 'md5'], 'HASH_DRIVER'],
]);

it('🛡️ refuse de démarrer en production avec une configuration dangereuse', function () {
    productionReadyConfig();
    config(['app.debug' => true]);
    app()->detectEnvironment(fn () => 'production');

    app(ProductionReadiness::class)->enforce();
})->throws(RuntimeException::class, 'APP_DEBUG');

it('ne bloque pas hors production (développement, tests)', function () {
    config(['app.debug' => true]);

    app(ProductionReadiness::class)->enforce();

    expect(true)->toBeTrue();
});

it('fournit une commande de diagnostic', function () {
    productionReadyConfig();
    config(['session.secure' => false]);

    $this->artisan('crm:check-production')
        ->expectsOutputToContain('SESSION_SECURE_COOKIE')
        ->assertFailed();

    productionReadyConfig();
    $this->artisan('crm:check-production')->assertSuccessful();
});

// --- Réponses ---------------------------------------------------------------------

it('répond en JSON RFC 9457 même à un navigateur qui demande du HTML', function (string $uri) {
    $this->withHeader('Accept', 'text/html')->get($uri)
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json');
})->with(['/', '/admin', '/.env', '/wp-login.php']);

it('pose les en-têtes de sécurité sur les erreurs 405, 422 et 429', function () {
    $responses = [
        $this->deleteJson('/v1/auth/me'),
        $this->postJson('/v1/auth/login', []),
    ];

    foreach (range(1, 31) as $i) {
        $last = $this->postJson('/v1/auth/login', ['login' => "x{$i}@proco.test", 'password' => 'x']);
    }
    $responses[] = $last;

    expect(array_map(fn ($r) => $r->status(), $responses))->toBe([405, 422, 429]);

    foreach ($responses as $response) {
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Type', 'application/problem+json');
    }
});

it('configure les cookies de session : HttpOnly, SameSite=Lax, chiffrés', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        ->and(config('session.encrypt'))->toBeTrue();
});

it('🛡️ n\'expose pas la documentation OpenAPI hors environnement local', function () {
    app()->detectEnvironment(fn () => 'production');

    expect($this->get('/docs/api')->status())->toBeIn([403, 404]);
    expect($this->get('/docs/api.json')->status())->toBeIn([403, 404]);
});

it('signale des limites d\'envoi PHP trop basses pour les pièces jointes de 10 Mo', function (string $upload, string $post, int $expected) {
    // Isoler ce contrôle : sauvegardes et exploitation réglées (leurs avertissements sont testés ailleurs).
    config([
        'backup.backup.password' => str_repeat('x', 32),
        'backup.backup.destination.disks' => ['backups_s3'],
        'filesystems.disks.backups_s3.driver' => 's3',
        'queue.default' => 'database',
        'crm.version' => '2026.12.13',
    ]);

    $readiness = new class($upload, $post) extends ProductionReadiness
    {
        public function __construct(private string $upload, private string $post) {}

        protected function iniBytes(string $directive): int
        {
            $value = $directive === 'upload_max_filesize' ? $this->upload : $this->post;

            return (int) $value * 1024 ** 2;
        }
    };

    expect($readiness->warnings())->toHaveCount($expected);
})->with([
    'valeurs PHP par défaut (2M / 8M)' => ['2', '8', 2],
    'suffisantes (12M / 16M)' => ['12', '16', 0],
    'post trop bas' => ['12', '8', 1],
]);
