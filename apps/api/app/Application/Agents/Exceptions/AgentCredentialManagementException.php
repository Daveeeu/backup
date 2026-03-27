<?php

namespace App\Application\Agents\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AgentCredentialManagementException extends RuntimeException
{
    public function __construct(
        private readonly string $codeName,
        private readonly int $status,
        private readonly array $errors = [],
        private readonly array $meta = [],
        ?string $message = null,
    ) {
        parent::__construct($message ?? 'Agent credential management failed.');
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

    public static function activeCredentialLimitReached(int $limit, int $activeCount): self
    {
        return new self(
            codeName: 'agent_active_credential_limit_reached',
            status: Response::HTTP_UNPROCESSABLE_ENTITY,
            message: 'Revoke or finish the current credential cutover before issuing another agent credential.',
            errors: [
                'credential' => [
                    'Revoke or finish the current credential cutover before issuing another agent credential.',
                ],
            ],
            meta: [
                'max_active_credentials' => $limit,
                'active_credential_count' => $activeCount,
            ],
        );
    }

    public static function missingRotationSource(): self
    {
        return new self(
            codeName: 'agent_credential_source_missing',
            status: Response::HTTP_UNPROCESSABLE_ENTITY,
            message: 'The selected agent does not have a credential source that can be rotated or reissued.',
            errors: [
                'credential' => [
                    'The selected agent does not have a credential source that can be rotated or reissued.',
                ],
            ],
        );
    }
}
