<?php

return [
    'provider' => env('MANAGED_STORAGE_PROVIDER', 's3'),
    'bucket' => env('MANAGED_STORAGE_BUCKET'),
    'region' => env('MANAGED_STORAGE_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
    'endpoint' => env('MANAGED_STORAGE_ENDPOINT'),
    'access_key_id' => env('MANAGED_STORAGE_ACCESS_KEY_ID'),
    'secret_access_key' => env('MANAGED_STORAGE_SECRET_ACCESS_KEY'),
    'use_path_style_endpoint' => env('MANAGED_STORAGE_USE_PATH_STYLE_ENDPOINT', false),
    'prefix' => env('MANAGED_STORAGE_PREFIX', 'managed-backups'),
    'terms' => [
        'version' => env('MANAGED_STORAGE_TERMS_VERSION', '2026-03-managed-storage-v1'),
        'document_uri' => env('MANAGED_STORAGE_TERMS_DOCUMENT_URI'),
    ],
];
