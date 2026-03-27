<?php

namespace App\Application\Agents\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AgentCredentialException extends RuntimeException
{
    public function __construct(
        private readonly string $codeName,
        private readonly int $status,
        private readonly array $errors = [],
        private readonly array $meta = [],
        ?string $message = null,
    ) {
        parent::__construct($message ?? 'Agent credential validation failed.');
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return array_merge([
            'code' => $this->codeName,
        ], $this->meta);
    }

    public static function missing(): self
    {
        return new self(
            codeName: 'agent_credentials_missing',
            status: Response::HTTP_UNAUTHORIZED,
            message: 'Agent credentials are required.',
        );
    }

    public static function invalid(): self
    {
        return new self(
            codeName: 'agent_credential_invalid',
            status: Response::HTTP_UNAUTHORIZED,
            message: 'The agent credentials are invalid.',
        );
    }

    public static function revoked(string $reason = 'revoked'): self
    {
        $code = $reason === 'rotated' ? 'agent_credential_superseded' : 'agent_credential_revoked';
        $message = $reason === 'rotated'
            ? 'The agent credential has been superseded by a rotated credential.'
            : 'The agent credential has been revoked.';

        return new self(
            codeName: $code,
            status: Response::HTTP_UNAUTHORIZED,
            message: $message,
            meta: [
                'reason' => $reason,
            ],
        );
    }

    public static function expired(): self
    {
        return new self(
            codeName: 'agent_credential_expired',
            status: Response::HTTP_UNAUTHORIZED,
            message: 'The agent credential has expired.',
        );
    }

    public static function rateLimited(int $retryAfterSeconds): self
    {
        return new self(
            codeName: 'agent_credential_rate_limited',
            status: Response::HTTP_TOO_MANY_REQUESTS,
            message: 'Too many invalid agent credential attempts. Try again later.',
            meta: [
                'retry_after_seconds' => $retryAfterSeconds,
            ],
        );
    }
}
