<?php

namespace App\Domain\Platform\Enums;

enum PlatformRole: string
{
    case Admin = 'platform_admin';
    case Ops = 'platform_ops';
    case Compliance = 'platform_compliance';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Platform admin',
            self::Ops => 'Platform ops',
            self::Compliance => 'Platform compliance',
        };
    }

    /**
     * @return list<string>
     */
    public function scopes(): array
    {
        return match ($this) {
            self::Admin => [
                PlatformAccessScope::InternalAdmin->value,
                PlatformAccessScope::ManagedStorageRead->value,
                PlatformAccessScope::ManagedStorageOps->value,
                PlatformAccessScope::ManagedStorageCompliance->value,
            ],
            self::Ops => [
                PlatformAccessScope::ManagedStorageRead->value,
                PlatformAccessScope::ManagedStorageOps->value,
            ],
            self::Compliance => [
                PlatformAccessScope::ManagedStorageRead->value,
                PlatformAccessScope::ManagedStorageCompliance->value,
            ],
        };
    }

    public function hasScope(string|PlatformAccessScope $scope): bool
    {
        $requested = $scope instanceof PlatformAccessScope ? $scope->value : trim($scope);

        return in_array(PlatformAccessScope::InternalAdmin->value, $this->scopes(), true)
            || in_array($requested, $this->scopes(), true);
    }
}
