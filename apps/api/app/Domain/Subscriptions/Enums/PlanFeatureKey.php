<?php

namespace App\Domain\Subscriptions\Enums;

enum PlanFeatureKey: string
{
    case ManagedStorageEnabled = 'managed_storage_enabled';

    public function label(): string
    {
        return match ($this) {
            self::ManagedStorageEnabled => 'Platform-managed storage',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManagedStorageEnabled => 'Allows backup artifacts to be stored inside the platform-managed object storage infrastructure.',
        };
    }
}
