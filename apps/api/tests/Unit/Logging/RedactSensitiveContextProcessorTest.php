<?php

namespace Tests\Unit\Logging;

use App\Logging\RedactSensitiveContextProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

class RedactSensitiveContextProcessorTest extends TestCase
{
    public function test_it_redacts_sensitive_context_values(): void
    {
        $processor = new RedactSensitiveContextProcessor;

        $record = $processor(new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'testing',
            level: Level::Info,
            message: 'payload',
            context: [
                'password' => 'super-secret',
                'encryption_passphrase' => 'backup-passphrase',
                'nested' => [
                    'secret_key' => 'minio-secret',
                    'checksum_sha256' => 'abc123',
                ],
            ],
            extra: [
                'authorization' => 'Bearer token',
            ],
        ));

        $this->assertSame('[REDACTED]', $record->context['password']);
        $this->assertSame('[REDACTED]', $record->context['encryption_passphrase']);
        $this->assertSame('[REDACTED]', $record->context['nested']['secret_key']);
        $this->assertSame('abc123', $record->context['nested']['checksum_sha256']);
        $this->assertSame('[REDACTED]', $record->extra['authorization']);
    }
}
