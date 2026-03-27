<?php

namespace App\Application\Secrets\Exceptions;

use RuntimeException;

class JobSecretUnavailableException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        private readonly string $codeValue,
        string $message,
        private readonly int $statusCode = 409,
        private readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return array_merge([
            'code' => $this->codeValue,
        ], $this->meta);
    }
}
