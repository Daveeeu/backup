<?php

return [
    'enforce_allowlist' => (bool) env('SAFE_NETWORK_TARGET_ENFORCE_ALLOWLIST', false),
    'allowlist_hosts' => array_values(array_filter(array_map(
        static fn (string $value): string => trim($value),
        explode(',', (string) env('SAFE_NETWORK_TARGET_ALLOWLIST_HOSTS', ''))
    ))),
    'allowlist_cidrs' => array_values(array_filter(array_map(
        static fn (string $value): string => trim($value),
        explode(',', (string) env('SAFE_NETWORK_TARGET_ALLOWLIST_CIDRS', ''))
    ))),
    'database_connect_timeout_seconds' => max(1, (int) env('RESOURCE_TEST_DATABASE_CONNECT_TIMEOUT_SECONDS', 3)),
    'storage_connect_timeout_seconds' => max(1, (int) env('RESOURCE_TEST_STORAGE_CONNECT_TIMEOUT_SECONDS', 3)),
    'storage_request_timeout_seconds' => max(1, (int) env('RESOURCE_TEST_STORAGE_REQUEST_TIMEOUT_SECONDS', 5)),
];
