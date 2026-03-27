<?php

namespace App\Application\Infrastructure\Networking;

readonly class ValidatedNetworkTarget
{
    /**
     * @param  list<string>  $resolvedIps
     */
    public function __construct(
        public string $originalHost,
        public string $validatedIp,
        public ?int $port = null,
        public ?string $scheme = null,
        public ?string $tlsServerName = null,
        public array $resolvedIps = [],
    ) {}

    public function requiresPinnedResolution(): bool
    {
        return ! $this->originalHostIsIp();
    }

    public function originalHostIsIp(): bool
    {
        return filter_var($this->originalHost, FILTER_VALIDATE_IP) !== false;
    }

    public function curlResolveEntry(): ?string
    {
        return $this->curlResolveEntryForHost($this->originalHost);
    }

    public function curlResolveEntryForHost(string $host): ?string
    {
        if (trim($host) === '' || $this->port === null) {
            return null;
        }

        return sprintf('%s:%d:%s', $host, $this->port, $this->validatedIp);
    }
}
