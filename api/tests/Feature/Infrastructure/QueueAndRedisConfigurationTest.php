<?php

/*
 * Files d'attente et Redis (phase 3, décision « Redis activé avec repli »).
 *
 * Invariant clé : `retry_after` d'une connexion doit dépasser le délai maximal des jobs qu'elle
 * transporte. Sinon un second worker reprend un job encore en cours : doublon, ou job marqué en
 * échec alors qu'il réussit (cas réel : export de 900 s sur une connexion à 90 s).
 */

use App\Jobs\GenerateTicketExport;
use App\Support\ProductionReadiness;
use App\Support\QueueTopology;

it('les connexions standard laissent plus de temps qu\'un worker n\'en accorde à un job', function (string $connection) {
    expect((int) config("queue.connections.{$connection}.retry_after"))->toBeGreaterThan(QueueTopology::WORKER_TIMEOUT);
})->with(['database', 'redis']);

it('les connexions longues dépassent le délai du plus long job', function (string $connection) {
    expect((int) config("queue.connections.{$connection}.retry_after"))->toBeGreaterThan((new GenerateTicketExport(1))->timeout);
})->with(['database-long', 'redis-long']);

it('l\'export de tickets part sur la connexion longue du pilote choisi', function (string $driver, string $expected) {
    config(['queue.default' => $driver]);

    $job = new GenerateTicketExport(1);

    expect($job->connection)->toBe($expected)->and($job->queue)->toBe(QueueTopology::LONG_QUEUE);
})->with([['database', 'database-long'], ['redis', 'redis-long'], ['sync', 'sync']]);

it('Redis bloque en attente de jobs au lieu d\'interroger en boucle', function () {
    expect(config('queue.connections.redis.block_for'))->toBeGreaterThan(0);
});

describe('🛡️ production avec Redis', function () {
    beforeEach(function () {
        // Configuration de production conforme par ailleurs (voir ProductionHardeningTest).
        config([
            'app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'session.secure' => true, 'session.http_only' => true, 'mail.default' => 'smtp',
        ]);
    });

    it('exige un mot de passe Redis dès qu\'un service l\'utilise', function () {
        config(['cache.default' => 'redis', 'database.redis.default.password' => null, 'database.redis.client' => 'predis']);

        expect(implode("\n", app(ProductionReadiness::class)->violations()))->toContain('REDIS_PASSWORD');
    });

    it('signale l\'extension phpredis manquante plutôt qu\'une panne à la première requête', function () {
        config(['queue.default' => 'redis', 'database.redis.client' => 'phpredis', 'database.redis.default.password' => 'secret']);

        expect(implode("\n", app(ProductionReadiness::class)->violations()))->toContain('phpredis');
    })->skip(fn () => extension_loaded('redis'), 'extension phpredis présente sur ce poste');

    it('ne dit rien de Redis quand l\'application garde les pilotes base de données (repli)', function () {
        config(['cache.default' => 'database', 'session.driver' => 'database', 'queue.default' => 'database']);

        expect(implode("\n", app(ProductionReadiness::class)->violations()))->not->toContain('Redis');
    });
});
