<?php

return [
    'poll_limit_default' => (int) env('BACKUP_JOB_POLL_LIMIT_DEFAULT', 3),
    'poll_limit_max' => (int) env('BACKUP_JOB_POLL_LIMIT_MAX', 10),
    'dispatch_stale_after_seconds' => (int) env('BACKUP_JOB_DISPATCH_STALE_AFTER_SECONDS', 120),
    'job_secret_ttl_minutes' => (int) env('BACKUP_JOB_SECRET_TTL_MINUTES', 60),
    'job_secret_prune_after_minutes' => (int) env('BACKUP_JOB_SECRET_PRUNE_AFTER_MINUTES', 1440),
    'legacy_job_secret_payload_mode' => env('BACKUP_JOB_LEGACY_SECRET_PAYLOAD_MODE', 'warn'),
    'managed_storage_reservation_default_bytes' => (int) env('BACKUP_MANAGED_STORAGE_RESERVATION_DEFAULT_BYTES', 512 * 1024 * 1024),
    'artifact_purge_queue' => env('BACKUP_ARTIFACT_PURGE_QUEUE', 'default'),
    'artifact_purge_stale_after_seconds' => (int) env('BACKUP_ARTIFACT_PURGE_STALE_AFTER_SECONDS', 1800),
    'artifact_purge_retry_base_minutes' => (int) env('BACKUP_ARTIFACT_PURGE_RETRY_BASE_MINUTES', 15),
];
