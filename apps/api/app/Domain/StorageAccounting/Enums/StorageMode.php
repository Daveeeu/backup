<?php

namespace App\Domain\StorageAccounting\Enums;

use App\Domain\StorageTargets\Enums\StorageTargetSource;

enum StorageMode: string
{
    case CustomerManaged = 'customer_managed';
    case PlatformManaged = 'platform_managed';

    public static function fromStorageTargetSource(StorageTargetSource|string|null $source): self
    {
        $value = $source instanceof StorageTargetSource ? $source->value : (string) $source;

        return match ($value) {
            StorageTargetSource::PlatformManaged->value => self::PlatformManaged,
            default => self::CustomerManaged,
        };
    }

    public static function fromLegacyArtifactSource(string|null $source): self
    {
        return match ((string) $source) {
            StorageTargetSource::PlatformManaged->value,
            self::PlatformManaged->value => self::PlatformManaged,
            default => self::CustomerManaged,
        };
    }

    public function legacyArtifactSource(): string
    {
        return match ($this) {
            self::CustomerManaged => StorageTargetSource::UserProvided->value,
            self::PlatformManaged => StorageTargetSource::PlatformManaged->value,
        };
    }
}
