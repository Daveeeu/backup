<?php

namespace App\Domain\Subscriptions\Enums;

enum WorkspaceSubscriptionStatus: string
{
    case Active = 'active';
    case Trialing = 'trialing';
    case PastDue = 'past_due';
    case Canceled = 'canceled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Trialing => 'Trialing',
            self::PastDue => 'Past due',
            self::Canceled => 'Canceled',
            self::Expired => 'Expired',
        };
    }

    public function allowsManagedStorageWrites(): bool
    {
        return match ($this) {
            self::Active, self::Trialing => true,
            self::PastDue, self::Canceled, self::Expired => false,
        };
    }

    public function managedStorageDegradationMode(): string
    {
        return $this->allowsManagedStorageWrites()
            ? 'none'
            : 'read_only_existing_artifacts';
    }

    public function managedStorageBlockedReason(): ?string
    {
        return match ($this) {
            self::PastDue => 'subscription_past_due',
            self::Canceled => 'subscription_canceled',
            self::Expired => 'subscription_expired',
            default => null,
        };
    }
}
