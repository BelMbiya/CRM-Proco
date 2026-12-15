<?php

namespace App\Services\System\Metrics;

use DateTimeInterface;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Carbon;

/**
 * Production (Redis) : un hachage par minute, tous les compteurs d'une requête envoyés en UN
 * pipeline (un seul aller-retour réseau, ~0,1 ms). HINCRBY est atomique : aucun verrou, aucune
 * perte entre requêtes simultanées. Les clés expirent seules au bout de 2 h.
 */
final class RedisMetricsRecorder implements MetricsRecorder
{
    private const PREFIX = 'crm:metrics:';

    private const TTL_SECONDS = 7200;

    /** Connexion résolue au premier usage : construire le recorder n'ouvre aucun socket. */
    public function __construct(private readonly Factory $factory, private readonly ?string $connection = null) {}

    private function redis(): Connection
    {
        /** @var Connection */
        return $this->factory->connection($this->connection);
    }

    public function recordRequest(int $status, float $durationMs): void
    {
        $key = $this->key(Carbon::now());
        $bucket = 'lat'.LatencyHistogram::bucketOf($durationMs);

        $commands = function ($pipe) use ($key, $status, $bucket): void {
            $pipe->hincrby($key, 'requests', 1);
            if ($status >= 500) {
                $pipe->hincrby($key, '5xx', 1);
            } elseif ($status >= 400) {
                $pipe->hincrby($key, '4xx', 1);
            }
            $pipe->hincrby($key, $bucket, 1);
            $pipe->expire($key, self::TTL_SECONDS);
        };

        // Un seul aller-retour réseau : pipeline natif de phpredis, ou celui du client Predis.
        $redis = $this->redis();
        if ($redis instanceof PhpRedisConnection) {
            $redis->pipeline($commands);
        } else {
            $redis->command('pipeline', [$commands]);
        }
    }

    public function sample(DateTimeInterface $minute): MinuteSample
    {
        /** @var array<string, string>|false|null $fields */
        $fields = $this->redis()->command('hgetall', [$this->key(Carbon::instance($minute))]);
        $fields = is_array($fields) ? $fields : [];
        $read = fn (string $field): int => (int) ($fields[$field] ?? 0);

        return new MinuteSample(
            requests: $read('requests'),
            errors4xx: $read('4xx'),
            errors5xx: $read('5xx'),
            latencyBuckets: array_map(fn (int $index) => $read('lat'.$index), range(0, LatencyHistogram::SIZE - 1)),
        );
    }

    private function key(Carbon $moment): string
    {
        return self::PREFIX.$moment->copy()->utc()->format('YmdHi');
    }
}
