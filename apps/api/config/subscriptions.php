<?php

return [
    'default_plan_code' => env('DEFAULT_WORKSPACE_PLAN_CODE', 'free'),
    'plans' => [
        'free' => [
            'name' => 'Free',
            'description' => 'Starter workspace plan for onboarding and low-volume usage.',
            'currency' => 'USD',
            'price_monthly_amount' => 0,
            'limits' => [
                'agents' => 2,
                'database_connections' => 3,
                'storage_targets' => 2,
                'active_backup_policies' => 3,
                'artifact_retention_days' => 7,
                'members' => 3,
            ],
            'upgrade' => [
                'billing_enabled' => false,
                'title' => 'Need more backup capacity?',
                'description' => 'Billing is not enabled yet. Upgrade flows stay placeholder-only until paid plans launch.',
                'cta_label' => 'Upgrade coming soon',
            ],
        ],
    ],
];
