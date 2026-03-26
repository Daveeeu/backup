<?php

namespace App\Domain\StorageAccounting\Enums;

enum StorageUsageEventType: string
{
    case ArtifactRegistered = 'artifact_registered';
    case ArtifactUpdated = 'artifact_updated';
    case ArtifactDeleted = 'artifact_deleted';
    case ArtifactRestored = 'artifact_restored';
    case UsageRecalculated = 'usage_recalculated';
}
