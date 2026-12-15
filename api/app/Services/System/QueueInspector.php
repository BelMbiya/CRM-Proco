<?php

namespace App\Services\System;

use App\Support\QueueTopology;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * État des files d'attente (lecture seule) : profondeur par file, ancienneté du plus vieux job
 * en attente (pilote base de données), jobs échoués récents.
 */
class QueueInspector
{
    private const STANDARD_QUEUES = ['high', 'default', 'low'];

    /**
     * @return array<string, int> profondeur par file
     */
    public function depth(): array
    {
        $depth = [];

        foreach ($this->topology() as [$connection, $queue]) {
            try {
                $depth[$queue] = Queue::connection($connection)->size($queue);
            } catch (Throwable) {
                $depth[$queue] = 0;
            }
        }

        return $depth;
    }

    /**
     * Plus vieux job prêt à être traité mais jamais pris, par file (pilote base de données seulement :
     * Redis ne l'expose pas). Un âge élevé signifie qu'aucun worker n'écoute cette file.
     *
     * @return array<string, int> secondes d'attente par file
     */
    public function oldestPendingSeconds(): array
    {
        $oldest = [];
        $now = now()->getTimestamp();

        foreach ($this->topology() as [$connection, $queue]) {
            if (config("queue.connections.{$connection}.driver") !== 'database') {
                continue;
            }

            $availableAt = DB::connection(config("queue.connections.{$connection}.connection"))
                ->table((string) config("queue.connections.{$connection}.table", 'jobs'))
                ->where('queue', $queue)
                ->whereNull('reserved_at')
                ->where('available_at', '<=', $now)
                ->min('available_at');

            if (is_numeric($availableAt)) {
                $oldest[$queue] = max(0, $now - (int) $availableAt);
            }
        }

        return $oldest;
    }

    public function failedSince(int $hours): int
    {
        return DB::table((string) config('queue.failed.table', 'failed_jobs'))
            ->where('failed_at', '>=', now()->subHours($hours))
            ->count();
    }

    public function isSynchronous(): bool
    {
        return config('queue.default') === 'sync';
    }

    /**
     * @return list<array{0: string, 1: string}> couples [connexion, file]
     */
    private function topology(): array
    {
        if ($this->isSynchronous()) {
            return [];
        }

        $standard = (string) config('queue.default');
        $pairs = array_map(fn (string $queue) => [$standard, $queue], self::STANDARD_QUEUES);
        $pairs[] = [QueueTopology::longConnection(), QueueTopology::LONG_QUEUE];

        return $pairs;
    }
}
