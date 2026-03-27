<?php

namespace App\Logging;

use Monolog\LogRecord;

class RedactSensitiveContextProcessor
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: $this->sanitize($record->context),
            extra: $this->sanitize($record->extra),
        );
    }

    private function sanitize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sanitized = [];

        foreach ($value as $key => $item) {
            $normalizedKey = is_string($key) ? strtolower(trim($key)) : null;

            if ($normalizedKey !== null && $this->isSensitiveKey($normalizedKey)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = $this->sanitize($item);
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        if (in_array($key, ['checksum_sha256', 'fingerprint', 'key_algorithm', 'credential_id'], true)) {
            return false;
        }

        return str_contains($key, 'password')
            || str_contains($key, 'passphrase')
            || str_contains($key, 'secret')
            || str_contains($key, 'token')
            || $key === 'authorization'
            || $key === 'access_key';
    }
}
