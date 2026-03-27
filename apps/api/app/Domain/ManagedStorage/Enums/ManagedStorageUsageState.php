<?php

namespace App\Domain\ManagedStorage\Enums;

enum ManagedStorageUsageState: string
{
    case Healthy = 'healthy';
    case Warning = 'warning';
    case Exhausted = 'exhausted';
    case Empty = 'empty';
}
