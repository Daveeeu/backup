<?php

namespace App\Application\Infrastructure\Networking;

use RuntimeException;

class UnsafeNetworkTargetException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        private readonly string $reason,
        string $message,
        private readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return array_merge([
            'blocked_by_network_policy' => true,
            'network_policy_reason' => $this->reason,
        ], $this->meta);
    }
}
