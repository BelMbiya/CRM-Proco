<?php

use App\Services\System\Health\Checks\DiskCheck;

/*
 * Espace disque : le volume de l'application, plus les volumes déclarés dans CRM_DISK_CHECK_PATHS.
 * Cas réel : pile Ubuntu sous WSL — son disque virtuel annonce ~1 To libre, mais c'est un fichier
 * (ext4.vhdx) posé sur D:, qui n'a que quelques Go. Le volume le plus contraint fait foi.
 */

/** @param array<string, array{0: float, 1: float}|null> $volumes chemin → [libre, total] (null = illisible) */
function diskCheckWith(array $volumes): DiskCheck
{
    return new class($volumes) extends DiskCheck
    {
        /** @param array<string, array{0: float, 1: float}|null> $volumes */
        public function __construct(private array $volumes) {}

        protected function space(string $path): ?array
        {
            return $this->volumes[$path] ?? null;
        }
    };
}

const GO = 1024 ** 3;

it('mesure le volume de l\'application par défaut', function () {
    config(['crm.disk_check_paths' => []]);

    $result = diskCheckWith([storage_path() => [500 * GO, 1000 * GO]])->run();

    expect($result->status)->toBe('ok')
        ->and($result->summary)->toBe('500,0 Go libres sur 1 000,0 Go (50,0 %).');
});

it('retient le volume déclaré le plus contraint (disque virtuel posé sur un disque presque plein)', function () {
    config(['crm.disk_check_paths' => ['Disque D:' => '/mnt/d']]);

    $result = diskCheckWith([
        storage_path() => [953 * GO, 1007 * GO],
        '/mnt/d' => [5.2 * GO, 300 * GO],
    ])->run();

    expect($result->status)->toBe('critical')
        ->and($result->summary)->toBe('Disque presque plein : 5,2 Go libres sur 300,0 Go (1,7 %) — Disque D:.')
        ->and($result->details['volume'])->toBe('Disque D:')
        ->and(json_encode($result->details))->not->toContain('/mnt/d');
});

it('signale un volume déclaré illisible plutôt que de l\'ignorer', function () {
    config(['crm.disk_check_paths' => ['Disque X:' => '/mnt/x']]);

    $result = diskCheckWith([storage_path() => [500 * GO, 1000 * GO]])->run();

    expect($result->status)->toBe('warning')
        ->and($result->summary)->toBe('Espace disque illisible : Disque X:.');
});

it('lit CRM_DISK_CHECK_PATHS « libellé=chemin » (virgules, espaces et vides ignorés ; libellé par défaut)', function () {
    $_SERVER['CRM_DISK_CHECK_PATHS'] = $_ENV['CRM_DISK_CHECK_PATHS'] = ' Disque D:=/mnt/d , ,/mnt/c';
    putenv('CRM_DISK_CHECK_PATHS= Disque D:=/mnt/d , ,/mnt/c');

    try {
        expect((require config_path('crm.php'))['disk_check_paths'])->toBe(['Disque D:' => '/mnt/d', 'Volume 2' => '/mnt/c']);
    } finally {
        unset($_SERVER['CRM_DISK_CHECK_PATHS'], $_ENV['CRM_DISK_CHECK_PATHS']);
        putenv('CRM_DISK_CHECK_PATHS');
    }
});
