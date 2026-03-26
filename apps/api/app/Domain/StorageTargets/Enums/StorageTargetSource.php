<?php

namespace App\Domain\StorageTargets\Enums;

enum StorageTargetSource: string
{
    case UserProvided = 'user_provided';
    case PlatformManaged = 'platform_managed';
}
