<?php

return [
    'registration_token_ttl_minutes' => (int) env('AGENT_REGISTRATION_TOKEN_TTL_MINUTES', 60),
    'offline_after_seconds' => (int) env('AGENT_OFFLINE_AFTER_SECONDS', env('AGENT_HEARTBEAT_GRACE_PERIOD', 90)),
];
