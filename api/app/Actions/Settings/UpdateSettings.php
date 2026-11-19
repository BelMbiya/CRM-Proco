<?php

namespace App\Actions\Settings;

use App\Contracts\SettingsRepository;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Modifie des paramètres, avec audit avant/après des seules valeurs réellement changées.
 *
 * Concurrence : verrou consultatif PostgreSQL limité à la transaction. Deux administrateurs qui
 * enregistrent en même temps sont sérialisés ; chaque audit reflète l'état réel qu'il remplace.
 */
class UpdateSettings
{
    private const LOCK_KEY = 'crm.settings';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $values  valeurs validées et normalisées
     * @return array<string, mixed> paramètres après modification
     */
    public function handle(User $actor, array $values): array
    {
        DB::transaction(function () use ($actor, $values): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);

            $current = $this->settings->all();
            $before = [];
            $after = [];

            foreach ($values as $key => $value) {
                if ($current[$key] !== $value) {
                    $before[$key] = $current[$key];
                    $after[$key] = $value;
                }
            }

            if ($after === []) {
                return;
            }

            $this->settings->put($after, $actor);
            $this->audit->record('settings.updated', changes: ['before' => $before, 'after' => $after], actor: $actor);
        }, attempts: 3);

        return $this->settings->all();
    }
}
