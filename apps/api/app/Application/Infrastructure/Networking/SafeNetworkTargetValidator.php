<?php

namespace App\Application\Infrastructure\Networking;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SafeNetworkTargetValidator
{
    public function __construct(
        private readonly NetworkAddressResolver $resolver,
    ) {}

    public function validateHost(
        string $host,
        ?int $port = null,
        string $targetType = 'resource_connection_test',
    ): ValidatedNetworkTarget {
        $normalizedHost = $this->normalizeHost($host);

        if ($normalizedHost === '') {
            $this->block(
                reason: 'host_missing',
                message: 'Connection tests require a valid host.',
                targetType: $targetType,
                host: $host,
            );
        }

        $hostAllowlisted = $this->matchesAllowedHost($normalizedHost);

        if (! $hostAllowlisted && $this->isBlockedHostname($normalizedHost)) {
            $this->block(
                reason: 'blocked_hostname',
                message: sprintf('Connection tests do not allow the host "%s".', $normalizedHost),
                targetType: $targetType,
                host: $normalizedHost,
            );
        }

        $resolvedIps = $this->resolver->resolve($normalizedHost);

        if ($resolvedIps === []) {
            $this->block(
                reason: 'resolution_failed',
                message: sprintf('Connection tests require a host that resolves to a public IP address. "%s" could not be resolved safely.', $normalizedHost),
                targetType: $targetType,
                host: $normalizedHost,
            );
        }

        $allowlistedIps = array_values(array_filter(
            $resolvedIps,
            fn (string $ip): bool => $this->matchesAllowedCidr($ip)
        ));

        if ($this->enforceAllowlist() && ! $hostAllowlisted && $allowlistedIps === []) {
            $this->block(
                reason: 'host_not_allowlisted',
                message: sprintf('Connection tests only allow explicitly approved targets. "%s" is not on the allowlist.', $normalizedHost),
                targetType: $targetType,
                host: $normalizedHost,
                resolvedIps: $resolvedIps,
            );
        }

        foreach ($resolvedIps as $ip) {
            if ($hostAllowlisted || $this->matchesAllowedCidr($ip)) {
                continue;
            }

            if (! $this->isPublicAddress($ip)) {
                $this->block(
                    reason: 'resolved_private_or_reserved_ip',
                    message: sprintf('Connection tests do not allow "%s" because it resolves to a private or reserved IP address.', $normalizedHost),
                    targetType: $targetType,
                    host: $normalizedHost,
                    resolvedIps: $resolvedIps,
                );
            }
        }

        $validatedIp = $allowlistedIps[0] ?? $resolvedIps[0];

        return new ValidatedNetworkTarget(
            originalHost: $normalizedHost,
            validatedIp: $validatedIp,
            port: $port,
            tlsServerName: filter_var($normalizedHost, FILTER_VALIDATE_IP) === false ? $normalizedHost : null,
            resolvedIps: $resolvedIps,
        );
    }

    public function validateUrl(?string $url, string $targetType = 'resource_connection_test'): ?ValidatedNetworkTarget
    {
        $normalizedUrl = is_string($url) ? trim($url) : '';

        if ($normalizedUrl === '') {
            return null;
        }

        $parsed = parse_url($normalizedUrl);

        if (! is_array($parsed) || ! isset($parsed['host']) || ! is_string($parsed['host'])) {
            $this->block(
                reason: 'invalid_url_host',
                message: 'Connection tests require a valid HTTP or HTTPS endpoint host.',
                targetType: $targetType,
                host: $normalizedUrl,
            );
        }

        if (
            isset($parsed['scheme'])
            && is_string($parsed['scheme'])
            && ! in_array(strtolower($parsed['scheme']), ['http', 'https'], true)
        ) {
            $this->block(
                reason: 'invalid_url_scheme',
                message: 'Connection tests only allow HTTP or HTTPS endpoint schemes.',
                targetType: $targetType,
                host: $normalizedUrl,
            );
        }

        $scheme = isset($parsed['scheme']) && is_string($parsed['scheme'])
            ? strtolower($parsed['scheme'])
            : null;
        $port = isset($parsed['port']) && is_int($parsed['port'])
            ? $parsed['port']
            : $this->defaultPortForScheme($scheme);
        $validatedTarget = $this->validateHost(
            $parsed['host'],
            $port,
            $targetType,
        );

        return new ValidatedNetworkTarget(
            originalHost: $validatedTarget->originalHost,
            validatedIp: $validatedTarget->validatedIp,
            port: $port,
            scheme: $scheme,
            tlsServerName: $validatedTarget->tlsServerName,
            resolvedIps: $validatedTarget->resolvedIps,
        );
    }

    private function normalizeHost(string $host): string
    {
        return Str::of(trim($host))
            ->trim('.')
            ->lower()
            ->toString();
    }

    private function isBlockedHostname(string $host): bool
    {
        if ($host === 'localhost' || $host === 'localhost.localdomain') {
            return true;
        }

        return str_ends_with($host, '.internal');
    }

    private function isPublicAddress(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }

    private function enforceAllowlist(): bool
    {
        return (bool) config('network-targets.enforce_allowlist', false);
    }

    private function matchesAllowedHost(string $host): bool
    {
        foreach ((array) config('network-targets.allowlist_hosts', []) as $allowedHost) {
            $normalizedAllowedHost = $this->normalizeHost((string) $allowedHost);

            if ($normalizedAllowedHost === '') {
                continue;
            }

            if ($normalizedAllowedHost === $host) {
                return true;
            }

            if (str_starts_with($normalizedAllowedHost, '*.')) {
                $suffix = substr($normalizedAllowedHost, 1);

                if ($suffix !== false && str_ends_with($host, $suffix)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function matchesAllowedCidr(string $ip): bool
    {
        foreach ((array) config('network-targets.allowlist_cidrs', []) as $cidr) {
            if ($this->ipInCidr($ip, (string) $cidr)) {
                return true;
            }
        }

        return false;
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        $cidr = trim($cidr);
        if ($cidr === '') {
            return false;
        }

        if (! str_contains($cidr, '/')) {
            return $ip === $cidr;
        }

        [$subnet, $prefixLength] = explode('/', $cidr, 2);
        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);

        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $prefixLength = (int) $prefixLength;
        $maxBits = strlen($ipBinary) * 8;

        if ($prefixLength < 0 || $prefixLength > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($prefixLength, 8);
        $remainingBits = $prefixLength % 8;

        if ($fullBytes > 0 && substr($ipBinary, 0, $fullBytes) !== substr($subnetBinary, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (~((1 << (8 - $remainingBits)) - 1)) & 0xFF;

        return (ord($ipBinary[$fullBytes]) & $mask) === (ord($subnetBinary[$fullBytes]) & $mask);
    }

    private function defaultPortForScheme(?string $scheme): ?int
    {
        return match ($scheme) {
            'http' => 80,
            'https' => 443,
            default => null,
        };
    }

    /**
     * @param  list<string>  $resolvedIps
     */
    private function block(
        string $reason,
        string $message,
        string $targetType,
        string $host,
        array $resolvedIps = [],
    ): never {
        Log::warning('resource connection test target blocked', [
            'target_type' => $targetType,
            'host' => $host,
            'resolved_ips' => $resolvedIps,
            'reason' => $reason,
        ]);

        throw new UnsafeNetworkTargetException(
            reason: $reason,
            message: $message,
            meta: [
                'target_type' => $targetType,
                'host' => $host,
                'resolved_ips' => $resolvedIps,
            ],
        );
    }
}
