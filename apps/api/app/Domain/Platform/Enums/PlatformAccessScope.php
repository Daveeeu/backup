<?php

namespace App\Domain\Platform\Enums;

enum PlatformAccessScope: string
{
    case InternalAdmin = 'internal_admin';
    case ManagedStorageRead = 'managed_storage.read';
    case ManagedStorageOps = 'managed_storage.ops';
    case ManagedStorageCompliance = 'managed_storage.compliance';

    public static function tryFromName(string $scope): ?self
    {
        return self::tryFrom(trim($scope));
    }
}
