<?php

return [
    'tenancy' => [
        'header' => env('TENANCY_HEADER', 'X-Tenant-Id'),
    ],
    'agent' => [
        'heartbeat_grace_period' => (int) env('AGENT_HEARTBEAT_GRACE_PERIOD', 90),
    ],
    'backups' => [
        'disk' => env('FILESYSTEM_DISK', 's3'),
        'bucket' => env('AWS_BUCKET'),
    ],
];
