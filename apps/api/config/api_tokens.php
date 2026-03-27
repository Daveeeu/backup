<?php

return [
    'default_expiration_days' => (int) env('API_TOKEN_DEFAULT_EXPIRATION_DAYS', 30),
    'max_expiration_days' => (int) env('API_TOKEN_MAX_EXPIRATION_DAYS', 90),
];
