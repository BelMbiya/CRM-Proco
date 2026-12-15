<?php

namespace App\Services\System\Health;

/**
 * Résultat d'un contrôle de santé : un état, une phrase lisible par un humain, des détails chiffrés.
 */
final readonly class CheckResult
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    /** Ordre de gravité, pour l'état global (le pire l'emporte). */
    public const SEVERITY = [self::OK => 0, self::WARNING => 1, self::CRITICAL => 2];

    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $status,
        public string $summary,
        public array $details = [],
    ) {}

    /** @param array<string, mixed> $details */
    public static function ok(string $summary, array $details = []): self
    {
        return new self(self::OK, $summary, $details);
    }

    /** @param array<string, mixed> $details */
    public static function warning(string $summary, array $details = []): self
    {
        return new self(self::WARNING, $summary, $details);
    }

    /** @param array<string, mixed> $details */
    public static function critical(string $summary, array $details = []): self
    {
        return new self(self::CRITICAL, $summary, $details);
    }
}
