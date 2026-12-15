<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Processeur Monolog appliqué à tous les canaux : remplace les valeurs sensibles par « [masqué] »,
 * à toute profondeur du contexte et des métadonnées. Dernier rempart si un appel de log passe par
 * erreur un mot de passe, un jeton ou un code 2FA (OWASP A09).
 */
final class RedactSensitiveData implements ProcessorInterface
{
    public const MASK = '[masqué]';

    /** Clés normalisées (minuscules, « - » → « _ »). */
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'new_password',
        'token', 'access_token', 'refresh_token', 'api_key', 'apikey', 'secret', 'client_secret',
        'two_factor_secret', 'recovery_codes', 'recovery_code', 'code', 'otp', 'totp',
        'authorization', 'cookie', 'set_cookie', 'x_xsrf_token', 'xsrf_token', '_token',
        'idempotency_key', 'remember_token', 'archive_password',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(context: $this->redact($record->context), extra: $this->redact($record->extra));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function redact(array $data, int $depth = 0): array
    {
        if ($depth > 8) {
            return $data;
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(str_replace('-', '_', strtolower($key)), self::SENSITIVE_KEYS, true)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value, $depth + 1);
            }
        }

        return $data;
    }
}
