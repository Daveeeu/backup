<?php

return [
    'poll_limit_default' => (int) env('BACKUP_JOB_POLL_LIMIT_DEFAULT', 3),
    'poll_limit_max' => (int) env('BACKUP_JOB_POLL_LIMIT_MAX', 10),
    'dispatch_stale_after_seconds' => (int) env('BACKUP_JOB_DISPATCH_STALE_AFTER_SECONDS', 120),
];
