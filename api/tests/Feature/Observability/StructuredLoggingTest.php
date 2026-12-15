<?php

/*
 * US-4.1 — Logs structurés de l'API : une requête = un identifiant, retrouvable dans toutes les
 * lignes qu'elle provoque (requête HTTP, SQL lent, jobs), sans jamais journaliser un secret.
 */

use App\Logging\RedactSensitiveData;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Level;
use Monolog\LogRecord;

const ULID_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

/** @return Collection<int, MessageLogged> */
function capturedLogs(): Collection
{
    return collect(test()->logged);
}

function logged(string $message): ?MessageLogged
{
    return capturedLogs()->first(fn (MessageLogged $entry) => $entry->message === $message);
}

function registerLoggingProbes(): void
{
    Route::middleware('api')->prefix('v1/_log-probe')->group(function () {
        Route::get('ok', fn () => ['ok' => true])->name('probe.ok');
        Route::get('boom', fn () => throw new RuntimeException('panne'));
    });
}

beforeEach(function () {
    $this->logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $entry) {
        $this->logged[] = $entry;
    });
});

describe('identifiant de requête', function () {
    it('attribue un ULID à chaque réponse, y compris les erreurs', function () {
        $ok = $this->getJson('/up');
        $unauthenticated = $this->getJson('/v1/auth/me')->assertUnauthorized();

        expect($ok->headers->get('X-Request-Id'))->toMatch(ULID_PATTERN)
            ->and($unauthenticated->headers->get('X-Request-Id'))->toMatch(ULID_PATTERN)
            ->and($ok->headers->get('X-Request-Id'))->not->toBe($unauthenticated->headers->get('X-Request-Id'));
    });

    it('reprend un identifiant valide transmis par le front (corrélation de bout en bout)', function () {
        $id = '01JF8Z6Q4M3T7V2W9X5Y1A0BCD';

        $this->withHeader('X-Request-Id', $id)->getJson('/v1/auth/me')->assertHeader('X-Request-Id', $id);
        $this->withHeader('X-Request-Id', '7b0f4c6e-2d3a-4f1b-9c8e-5a6d7e8f9a0b')->getJson('/up')
            ->assertHeader('X-Request-Id', '7b0f4c6e-2d3a-4f1b-9c8e-5a6d7e8f9a0b');
    });

    it('🛡️ remplace un identifiant forgé (injection dans les logs, taille démesurée)', function (string $forged) {
        $response = $this->withHeader('X-Request-Id', $forged)->getJson('/up');

        expect($response->headers->get('X-Request-Id'))->toMatch(ULID_PATTERN)->not->toBe($forged);
    })->with([
        'retour à la ligne' => "01JF8Z6Q4M3T7V2W9X5Y1A0BCD\nfaux log",
        'JSON' => '{"level":"error"}',
        '10 000 caractères' => str_repeat('A', 10000),
        'vide' => '',
    ]);

    it('figure dans le document d\'erreur 5xx pour que l\'utilisateur puisse le transmettre au support', function () {
        registerLoggingProbes();

        $response = $this->getJson('/v1/_log-probe/boom')->assertStatus(500);

        expect($response->json('request_id'))->toBe($response->headers->get('X-Request-Id'));
    });

    it('n\'est pas ajouté aux erreurs 4xx (contrat inchangé)', function () {
        $this->getJson('/v1/auth/me')->assertUnauthorized()->assertJsonMissingPath('request_id');
    });

    it('est exposé au navigateur et accepté en entrée par CORS', function () {
        expect(config('cors.allowed_headers'))->toContain('X-Request-Id')
            ->and(config('cors.exposed_headers'))->toContain('X-Request-Id');
    });
});

describe('journal des requêtes', function () {
    it('écrit une ligne par requête : route, statut, durée, utilisateur, SQL, identifiant', function () {
        registerLoggingProbes();
        $user = userWithRole('agent');
        $this->actingAs($user);

        $response = $this->getJson('/v1/_log-probe/ok?telephone=0815698378')->assertOk();

        $entry = logged('http.request');
        expect($entry)->not->toBeNull()
            ->and($entry->level)->toBe('info')
            ->and($entry->context)->toMatchArray([
                'request_id' => $response->headers->get('X-Request-Id'),
                'method' => 'GET',
                'route' => 'probe.ok',
                'status' => 200,
                'user' => $user->ulid,
            ])
            ->and($entry->context['duration_ms'])->toBeFloat()->toBeGreaterThanOrEqual(0)
            ->and($entry->context['queries'])->toBeInt();
    });

    it('🛡️ ne journalise jamais l\'URL brute ni ses paramètres (données personnelles)', function () {
        registerLoggingProbes();

        $this->getJson('/v1/_log-probe/ok?telephone=0815698378&email=a%40b.cd')->assertOk();

        expect(json_encode(logged('http.request')?->context))->not->toContain('0815698378')->not->toContain('telephone')->not->toContain('a@b.cd');
    });

    it('utilise le motif de route (sans valeur) quand la route n\'a pas de nom', function () {
        Route::middleware('api')->get('v1/_log-probe/items/{item}', fn () => ['ok' => true]);

        $this->getJson('/v1/_log-probe/items/SECRET-42')->assertOk();

        expect(logged('http.request')?->context['route'])->toBe('v1/_log-probe/items/{item}');
    });

    it('passe en erreur pour une réponse 5xx', function () {
        registerLoggingProbes();

        $this->getJson('/v1/_log-probe/boom')->assertStatus(500);

        expect(logged('http.request')?->level)->toBe('error');
    });

    it('passe en avertissement pour une requête lente', function () {
        registerLoggingProbes();
        config(['crm.logging.slow_request_ms' => 0]);

        $this->getJson('/v1/_log-probe/ok')->assertOk();

        expect(logged('http.request')?->level)->toBe('warning');
    });

    it('ignore la sonde de vie /up (bruit)', function () {
        $this->getJson('/up')->assertOk();

        expect(logged('http.request'))->toBeNull();
    });

    it('🛡️ une connexion ratée ne laisse ni mot de passe ni identifiant de connexion dans les logs', function () {
        $user = userWithRole('agent');

        $this->postJson('/v1/auth/login', ['login' => $user->email, 'password' => 'Mauvais-Secret-987'])->assertStatus(422);

        expect(json_encode(capturedLogs()->map(fn (MessageLogged $e) => [$e->message, $e->context])->all()))
            ->not->toContain('Mauvais-Secret-987')->not->toContain($user->email);
    });
});

describe('requêtes SQL lentes', function () {
    it('signale la requête avec son SQL, sans les valeurs liées', function () {
        config(['crm.logging.slow_query_ms' => 0]);

        DB::select('select ? as valeur', ['VALEUR-CONFIDENTIELLE']);

        $entry = logged('db.slow_query');
        expect($entry)->not->toBeNull()
            ->and($entry->level)->toBe('warning')
            ->and($entry->context['sql'])->toBe('select ? as valeur')
            ->and(json_encode($entry->context))->not->toContain('VALEUR-CONFIDENTIELLE');
    });

    it('reste silencieux sous le seuil', function () {
        config(['crm.logging.slow_query_ms' => 60_000]);

        DB::select('select 1');

        expect(logged('db.slow_query'))->toBeNull();
    });
});

describe('jobs', function () {
    it('journalise la fin d\'un job avec sa durée et l\'identifiant de la requête d\'origine', function () {
        Context::add('request_id', '01JF8Z6Q4M3T7V2W9X5Y1A0BCD');

        dispatch(function () {});

        $entry = logged('queue.job.processed');
        expect($entry)->not->toBeNull()
            ->and($entry->context['request_id'])->toBe('01JF8Z6Q4M3T7V2W9X5Y1A0BCD')
            ->and($entry->context['duration_ms'])->toBeFloat()
            ->and($entry->context)->toHaveKeys(['job', 'queue', 'attempts']);
    });

    it('journalise un échec en erreur, avec la classe de l\'exception', function () {
        try {
            dispatch(function () {
                throw new LogicException('échec simulé');
            });
        } catch (LogicException) {
        }

        $entry = logged('queue.job.failed');
        expect($entry)->not->toBeNull()
            ->and($entry->level)->toBe('error')
            ->and($entry->context['exception_class'])->toBe(LogicException::class);
    });
});

describe('masquage des données sensibles', function () {
    it('masque les secrets à toute profondeur, quelle que soit la casse', function () {
        $record = new LogRecord(new DateTimeImmutable, 'test', Level::Info, 'message', [
            'password' => 'P@ss',
            'Current_Password' => 'P@ss2',
            'nested' => ['token' => 'tok', 'deeper' => ['Authorization' => 'Bearer x', 'recovery_codes' => ['a', 'b']]],
            'headers' => ['cookie' => 'laravel_session=abc', 'x-xsrf-token' => 'xsrf', 'idempotency-key' => 'k'],
            'code' => '123456',
            'two_factor_secret' => 'JBSWY3DP',
            'ticket' => 'PRC-1',
        ], ['secret' => 's']);

        $redacted = (new RedactSensitiveData)($record);

        expect(json_encode([$redacted->context, $redacted->extra]))
            ->not->toContain('P@ss')->not->toContain('tok"')->not->toContain('Bearer')->not->toContain('laravel_session')
            ->not->toContain('xsrf"')->not->toContain('123456')->not->toContain('JBSWY3DP')->not->toContain('"s"')
            ->and($redacted->context['ticket'])->toBe('PRC-1')
            ->and($redacted->context['nested']['deeper']['Authorization'])->toBe('[masqué]');
    });

    it('écrit en production des lignes JSON valides, masquées, avec l\'identifiant de requête', function () {
        $path = storage_path('logs/test-'.uniqid().'.json.log');
        config(['logging.channels.json.path' => $path, 'logging.channels.json.driver' => 'single']);
        Context::add('request_id', '01JF8Z6Q4M3T7V2W9X5Y1A0BCD');

        Log::channel('json')->warning('essai', ['password' => 'Secret-123', 'ticket' => 'PRC-9']);

        $line = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        @unlink($path);

        expect($line['message'])->toBe('essai')
            ->and($line['level_name'])->toBe('WARNING')
            ->and($line['context']['password'])->toBe('[masqué]')
            ->and($line['context']['ticket'])->toBe('PRC-9')
            ->and(json_encode($line))->toContain('01JF8Z6Q4M3T7V2W9X5Y1A0BCD');
    });
});
