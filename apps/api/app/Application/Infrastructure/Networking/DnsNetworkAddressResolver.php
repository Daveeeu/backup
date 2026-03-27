<?php

namespace App\Application\Infrastructure\Networking;

class DnsNetworkAddressResolver implements NetworkAddressResolver
{
    public function resolve(string $host): array
    {
        $normalizedHost = trim($host);

        if ($normalizedHost === '') {
            return [];
        }

        if (filter_var($normalizedHost, FILTER_VALIDATE_IP) !== false) {
            return [$normalizedHost];
        }

        $addresses = [];

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($normalizedHost, DNS_A | DNS_AAAA);

            if (is_array($records)) {
                foreach ($records as $record) {
                    if (isset($record['ip']) && filter_var($record['ip'], FILTER_VALIDATE_IP) !== false) {
                        $addresses[] = $record['ip'];
                    }

                    if (isset($record['ipv6']) && filter_var($record['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }
        }

        if ($addresses === [] && function_exists('gethostbynamel')) {
            $fallback = @gethostbynamel($normalizedHost);

            if (is_array($fallback)) {
                foreach ($fallback as $address) {
                    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                        $addresses[] = $address;
                    }
                }
            }
        }

        return array_values(array_unique($addresses));
    }
}
