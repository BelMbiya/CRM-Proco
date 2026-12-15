<?php

/*
 * US-4.4 — Arrêt propre et déploiement sans coupure.
 *
 * Les fichiers de deploy/ sont du code : leurs invariants sont testés ici, pour qu'un réglage
 * modifié à la main (ex. stopwaitsecs raccourci) casse la suite plutôt qu'un export en production.
 */

use App\Jobs\GenerateCampaignExport;
use App\Jobs\GenerateTicketExport;
use App\Jobs\ImportCampaignContacts;
use App\Support\ProductionReadiness;
use App\Support\QueueTopology;
use Illuminate\Contracts\Foundation\MaintenanceMode;

function deployFile(string $path): string
{
    $file = dirname(base_path()).'/deploy/'.$path;
    expect(is_file($file))->toBeTrue("deploy/{$path} manquant");

    return (string) file_get_contents($file);
}

/** @return array<string, string> directives d'un programme Supervisor */
function supervisorProgram(string $file, string $program): array
{
    $ini = parse_ini_string(deployFile("supervisor/{$file}"), true, INI_SCANNER_RAW);
    expect($ini)->toBeArray()->toHaveKey("program:{$program}");

    return $ini["program:{$program}"];
}

function longestLongJobTimeout(): int
{
    return max(array_map(fn ($job) => $job->timeout, [
        new GenerateTicketExport(1), new GenerateCampaignExport(1), new ImportCampaignContacts(1),
    ]));
}

describe('workers de file (Supervisor)', function () {
    it('⚡ laisse au worker long le temps de finir son job avant de le tuer', function () {
        $program = supervisorProgram('crm-queue.conf', 'crm-queue-long');

        expect($program['stopsignal'] ?? 'TERM')->toBe('TERM')
            ->and((int) $program['stopwaitsecs'])->toBeGreaterThan(longestLongJobTimeout())
            ->and($program['command'])->toContain('--queue='.QueueTopology::LONG_QUEUE)
            ->and($program['command'])->toContain('--timeout='.longestLongJobTimeout());
    });

    it('⚡ laisse au worker standard le temps de finir son job, files par priorité', function () {
        $program = supervisorProgram('crm-queue.conf', 'crm-queue');

        expect($program['stopsignal'] ?? 'TERM')->toBe('TERM')
            ->and((int) $program['stopwaitsecs'])->toBeGreaterThan(QueueTopology::WORKER_TIMEOUT)
            ->and($program['command'])->toContain('--queue=high,default,low')
            ->and($program['command'])->toContain('--timeout='.QueueTopology::WORKER_TIMEOUT);
    });

    it('⚡ un job ne peut pas être repris par un autre worker pendant l\'arrêt (retry_after > stopwaitsecs)', function () {
        $long = supervisorProgram('crm-queue.conf', 'crm-queue-long');

        expect((int) config('queue.connections.database-long.retry_after'))->toBeGreaterThanOrEqual((int) $long['stopwaitsecs']);
    });

    it('recycle les workers régulièrement (fuites mémoire, nouveau code)', function () {
        foreach (['crm-queue', 'crm-queue-long'] as $name) {
            expect(supervisorProgram('crm-queue.conf', $name)['command'])->toContain('--max-time=')->toContain('--memory=');
        }
    });

    it('arrête Reverb proprement', function () {
        $program = supervisorProgram('crm-reverb.conf', 'crm-reverb');

        expect($program['command'])->toContain('reverb:start')
            ->and((int) $program['stopwaitsecs'])->toBeGreaterThan(0);
    });
});

describe('script de déploiement', function () {
    it('bascule la release de façon atomique et redémarre chaque processus proprement', function () {
        $script = deployFile('deploy.sh');

        expect($script)
            ->toContain('set -euo pipefail')
            ->toContain('mv -Tf')                // rename(2) : bascule atomique du lien « current »
            ->toContain('migrate --force')
            ->toContain('queue:restart')
            ->toContain('reverb:restart')
            ->toContain('schedule:interrupt')
            ->toContain('APP_VERSION');
    });

    it('🛡️ ne versionne aucun secret et partage .env et storage entre releases', function () {
        $script = deployFile('deploy.sh');

        expect($script)->toContain('shared/.env')->toContain('shared/storage')
            ->and($script)->not->toMatch('/PASSWORD=\S+/');
    });

    it('prévoit un retour arrière en une commande', function () {
        expect(deployFile('deploy.sh'))->toContain('rollback');
    });

    it('arrête Next.js proprement (SIGTERM, délai borné)', function () {
        $unit = deployFile('systemd/crm-web@.service');

        expect($unit)->toContain('KillSignal=SIGTERM')->toMatch('/TimeoutStopSec=\d+/');
    });

    it('⚡ API sous Octane : arrêt propre (SIGTERM) plus long que la plus longue requête', function () {
        $unit = deployFile('systemd/crm-api@.service');
        preg_match('/TimeoutStopSec=(\d+)/', $unit, $stop);

        expect($unit)->toContain('KillSignal=SIGTERM')->toContain('octane:start')->toContain('--port=%i')
            ->and((int) ($stop[1] ?? 0))->toBeGreaterThan((int) config('octane.max_execution_time'));
    });

    it('⚡ API déployée en bleu/vert : nouvelle instance vérifiée avant la bascule de Nginx', function () {
        $script = deployFile('deploy.sh');

        expect($script)->toContain('crm-api@')->toContain('API_UPSTREAM_FILE')->toContain('/up')
            ->and($script)->not->toContain('PHP_FPM_SERVICE');
    });

    it('🛡️ OPcache actif pour les workers Octane (SAPI cli), sans revalidation', function () {
        expect(deployFile('php/90-crm.ini'))->toMatch('/opcache\.enable_cli\s*=\s*1/')
            ->toMatch('/opcache\.validate_timestamps\s*=\s*0/');
    });

    it('🛡️ Nginx ne sert que public/ et masque les fichiers sensibles', function () {
        $nginx = deployFile('nginx/crm.conf');

        expect($nginx)->not->toContain('fastcgi_pass')->toContain('proxy_pass http://crm_api')
            ->toContain('include /etc/nginx/crm-api-upstream.conf')
            ->toContain('/current/api/public')
            ->toContain('client_max_body_size')
            ->toMatch('/location ~ \/\\\\\.\(\?!well-known\)/');
    });
});

describe('mode maintenance', function () {
    beforeEach(function () {
        $this->app->instance(MaintenanceMode::class, new class implements MaintenanceMode
        {
            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return true;
            }

            /** @return array<string, mixed> */
            public function data(): array
            {
                return ['retry' => 60, 'status' => 503, 'except' => [], 'secret' => null, 'redirect' => null, 'template' => null, 'refresh' => null];
            }
        });
    });

    it('répond 503 au format problème, avec un slug stable et Retry-After', function () {
        $response = $this->getJson('/v1/me');

        $response->assertStatus(503)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('Retry-After', '60')
            ->assertJsonPath('status', 503);

        expect((string) $response->json('type'))->toEndWith('/service-unavailable');
    });
});

describe('contrôle de production', function () {
    it('signale des files exécutées sans worker (QUEUE_CONNECTION=sync)', function () {
        config(['queue.default' => 'sync']);

        expect(implode("\n", app(ProductionReadiness::class)->warnings()))->toContain('QUEUE_CONNECTION');
    });

    it('signale une version applicative non renseignée', function () {
        config(['crm.version' => 'dev']);

        expect(implode("\n", app(ProductionReadiness::class)->warnings()))->toContain('APP_VERSION');
    });

    it('ne dit rien quand files et version sont réglées', function () {
        config(['queue.default' => 'database', 'crm.version' => '2026.12.13-abc1234']);

        $warnings = implode("\n", app(ProductionReadiness::class)->warnings());

        expect($warnings)->not->toContain('QUEUE_CONNECTION')->not->toContain('APP_VERSION');
    });
});

describe('PgBouncer (mode transaction)', function () {
    it('⚡ mode transaction, instructions préparées prises en charge (pdo_pgsql)', function () {
        $ini = deployFile('pgbouncer/pgbouncer.ini');

        expect($ini)->toMatch('/^pool_mode\s*=\s*transaction/m')
            ->toMatch('/^max_prepared_statements\s*=\s*[1-9]\d*/m');
    });

    it('🛡️ garde-fous identiques à ceux de l\'application, une base logique par profil', function () {
        $ini = deployFile('pgbouncer/pgbouncer.ini');

        foreach (['crm' => 'web', 'crm_console' => 'console'] as $alias => $profile) {
            expect($ini)->toMatch("/^{$alias}\s*=.*connect_query=/m");
            preg_match("/^{$alias}\s*=.*$/m", $ini, $line);

            foreach (config("crm.database.{$profile}") as $setting => $value) {
                expect($line[0])->toContain("{$setting}={$value}");
            }
        }
    });

    it('🛡️ écoute locale uniquement, authentification SCRAM', function () {
        $ini = deployFile('pgbouncer/pgbouncer.ini');

        expect($ini)->toMatch('/^listen_addr\s*=\s*127\.0\.0\.1/m')->toMatch('/^auth_type\s*=\s*scram-sha-256/m');
    });
});
