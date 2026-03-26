<?php

return [
    'default_plan_code' => env('DEFAULT_WORKSPACE_PLAN_CODE', 'free'),
    'plans' => [
        'free' => [
            'name' => 'Free',
            'description' => 'Starter workspace plan for onboarding and low-volume usage.',
            'currency' => 'USD',
            'price_monthly_amount' => 0,
            'features' => [
                'managed_storage_enabled' => false,
            ],
            'limits' => [
                'max_agents' => 2,
                'max_database_connections' => 3,
                'max_storage_targets' => 2,
                'max_active_backup_policies' => 3,
                'max_retention_days' => 7,
                'managed_storage_quota_gb' => 0,
                'members' => 3,
            ],
            'upgrade' => [
                'billing_enabled' => false,
                'title' => 'Need managed storage and higher limits?',
                'description' => 'Paid plans are not billable yet, but the entitlement model is already ready for managed storage and larger workspace quotas.',
                'cta_label' => 'Upgrade path coming soon',
            ],
        ],
        'pro' => [
            'name' => 'Pro',
            'description' => 'Growth plan with platform-managed storage, extended retention and higher protected capacity.',
            'currency' => 'USD',
            'price_monthly_amount' => 9900,
            'features' => [
                'managed_storage_enabled' => true,
            ],
            'limits' => [
                'max_agents' => 10,
                'max_database_connections' => 25,
                'max_storage_targets' => 8,
                'max_active_backup_policies' => 20,
                'max_retention_days' => 30,
                'managed_storage_quota_gb' => 250,
                'members' => 20,
            ],
            'upgrade' => [
                'billing_enabled' => false,
                'title' => 'Managed storage is enabled on Pro',
                'description' => 'Billing remains placeholder-only, but this plan definition is ready for future checkout and quota-based enforcement.',
                'cta_label' => 'Upgrade automation pending',
            ],
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'description' => 'High-capacity plan for larger backup fleets with managed storage and longer retention envelopes.',
            'currency' => 'USD',
            'price_monthly_amount' => 29900,
            'features' => [
                'managed_storage_enabled' => true,
            ],
            'limits' => [
                'max_agents' => 100,
                'max_database_connections' => 250,
                'max_storage_targets' => 25,
                'max_active_backup_policies' => 200,
                'max_retention_days' => 365,
                'managed_storage_quota_gb' => 2048,
                'members' => 100,
            ],
            'upgrade' => [
                'billing_enabled' => false,
                'title' => 'Enterprise onboarding',
                'description' => 'Use this plan shape for larger workspace entitlements and managed storage lifecycle automation later.',
                'cta_label' => 'Contact sales placeholder',
            ],
        ],
    ],
];
