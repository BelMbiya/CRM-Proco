<?php

/*
 * Coût des métriques par requête HTTP (exigence : aucune latence ajoutée).
 *
 * Mesure de départ (cache en base) : ~8 ms de travail après chaque réponse, dont 7 ms pour les
 * compteurs (transaction + SELECT … FOR UPDATE par compteur, 6 à 8 allers-retours SQL).
 * Cible : un seul aller-retour — une instruction SQL atomique (repli base), ou un pipeline Redis.
 */

use App\Services\System\Metrics\DatabaseMetricsRecorder;
use App\Services\System\Metrics\MetricsRecorder;
use App\Services\System\Metrics\RedisMetricsRecorder;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

function freshRecorder(): MetricsRecorder
{
    app()->forgetInstance(MetricsRecorder::class);

    return app(MetricsRecorder::class);
}

it('choisit le recorder selon le cache : Redis en production, la base en repli', function () {
    config(['cache.default' => 'database']);
    expect(freshRecorder())->toBeInstanceOf(DatabaseMetricsRecorder::class);

    config(['cache.default' => 'redis']);
    expect(freshRecorder())->toBeInstanceOf(RedisMetricsRecorder::class);
});

it('⚡ repli base : UNE seule instruction SQL par requête, sans transaction', function () {
    config(['cache.default' => 'database']);
    $recorder = freshRecorder();
    $recorder->recordRequest(200, 10.0); // ligne de la minute déjà créée : cas courant

    $transactions = 0;
    Event::listen(TransactionBeginning::class, function () use (&$transactions) {
        $transactions++;
    });
    DB::flushQueryLog();
    DB::enableQueryLog();

    $recorder->recordRequest(503, 30.0);

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and(strtolower($queries[0]['query']))->toStartWith('insert into')->toContain('on conflict')
        ->and($transactions)->toBe(0);
});

it('repli base : compte requêtes, erreurs et latence exactement', function () {
    config(['cache.default' => 'database']);
    $recorder = freshRecorder();

    $recorder->recordRequest(200, 10.0);   // seau 0 (< 50 ms)
    $recorder->recordRequest(404, 120.0);  // seau 2 (100–250 ms)
    $recorder->recordRequest(500, 9000.0); // dernier seau (> 5 s)
    $recorder->recordRequest(201, 10.0);

    $sample = $recorder->sample(now());

    expect($sample->requests)->toBe(4)
        ->and($sample->errors4xx)->toBe(1)
        ->and($sample->errors5xx)->toBe(1)
        ->and($sample->latencyBuckets)->toBe([2, 0, 1, 0, 0, 0, 0, 1]);
});

it('repli base : une minute sans requête donne un échantillon vide', function () {
    config(['cache.default' => 'database']);

    expect(freshRecorder()->sample(now()->subHour())->isEmpty())->toBeTrue();
});

it('⚡ repli base : l\'agrégation ne réécrit pas les compteurs déjà en base (pas de double comptage)', function () {
    config(['cache.default' => 'database']);
    $recorder = freshRecorder();
    $minute = now()->subMinute()->startOfMinute();

    $this->travelTo($minute->copy()->addSeconds(10));
    $recorder->recordRequest(200, 10.0);
    $recorder->recordRequest(200, 10.0);
    $this->travelBack();

    $this->artisan('crm:metrics:flush')->assertSuccessful();
    $this->artisan('crm:metrics:flush')->assertSuccessful();

    expect(DB::table('system_metric_points')->where('minute', $minute)->value('requests'))->toBe(2);
});
