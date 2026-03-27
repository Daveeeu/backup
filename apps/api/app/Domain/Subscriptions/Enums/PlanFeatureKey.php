<?php

namespace App\Domain\Subscriptions\Enums;

enum PlanFeatureKey: string
{
    case ManagedStorageEnabled = 'managed_storage_enabled';
    case PrioritySupportPlaceholder = 'priority_support_placeholder';

    public function label(): string
    {
        return match ($this) {
            self::ManagedStorageEnabled => 'Platform-managed storage',
            self::PrioritySupportPlaceholder => 'Priority support placeholder',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManagedStorageEnabled => 'Allows backup artifacts to be stored inside the platform-managed object storage infrastructure.',
            self::PrioritySupportPlaceholder => 'Placeholder capability that marks plans intended for future priority support and billing-aware routing.',
        };
    }
}
