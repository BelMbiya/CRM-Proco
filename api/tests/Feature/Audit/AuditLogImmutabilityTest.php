<?php

/*
 * US-0.7 (socle) — Le journal d'audit est en ajout seul.
 */

use App\Exceptions\ImmutableRecordException;
use App\Models\AuditLog;
use App\Services\Audit\AuditLogger;

it('enregistre une entrée via le service d\'audit', function () {
    app(AuditLogger::class)->record('test.action', metadata: ['cle' => 'valeur']);

    $log = AuditLog::query()->sole();

    expect($log->action)->toBe('test.action')
        ->and($log->metadata)->toBe(['cle' => 'valeur'])
        ->and($log->ulid)->toBeString()->toHaveLength(26);
});

it('🛡️ interdit la modification d\'une entrée', function () {
    app(AuditLogger::class)->record('test.action');

    AuditLog::query()->sole()->update(['action' => 'falsifié']);
})->throws(ImmutableRecordException::class);

it('🛡️ interdit la suppression d\'une entrée', function () {
    app(AuditLogger::class)->record('test.action');

    AuditLog::query()->sole()->delete();
})->throws(ImmutableRecordException::class);

it('🛡️ retire les champs sensibles des valeurs avant/après', function () {
    app(AuditLogger::class)->record('user.updated', changes: [
        'before' => ['name' => 'A', 'password' => 'x', 'two_factor_secret' => 'y', 'remember_token' => 'z'],
        'after' => ['name' => 'B', 'password' => 'x2'],
    ]);

    $changes = AuditLog::query()->sole()->changes;

    expect($changes['before'])->toBe(['name' => 'A'])
        ->and($changes['after'])->toBe(['name' => 'B']);
});
