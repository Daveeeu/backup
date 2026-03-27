<?php

return [
    'registration_token_ttl_minutes' => (int) env('AGENT_REGISTRATION_TOKEN_TTL_MINUTES', 60),
    'offline_after_seconds' => (int) env('AGENT_OFFLINE_AFTER_SECONDS', env('AGENT_HEARTBEAT_GRACE_PERIOD', 90)),
    'secret_hash_driver' => env('AGENT_SECRET_HASH_DRIVER', 'argon2id'),
    'auth_failure_max_attempts' => (int) env('AGENT_AUTH_FAILURE_MAX_ATTEMPTS', 6),
    'auth_failure_decay_seconds' => (int) env('AGENT_AUTH_FAILURE_DECAY_SECONDS', 300),
    'rotate_credentials_on_rehash' => filter_var(env('AGENT_ROTATE_CREDENTIALS_ON_REHASH', true), FILTER_VALIDATE_BOOL),
    'credential_rotate_rate_limit_per_minute' => (int) env('AGENT_CREDENTIAL_ROTATE_RATE_LIMIT_PER_MINUTE', 12),
    'max_active_credentials' => (int) env('AGENT_MAX_ACTIVE_CREDENTIALS', 2),
];
