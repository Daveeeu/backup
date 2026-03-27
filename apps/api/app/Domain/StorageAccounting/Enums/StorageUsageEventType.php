<?php

namespace App\Domain\StorageAccounting\Enums;

enum StorageUsageEventType: string
{
    case ArtifactRegistered = 'artifact_registered';
    case ArtifactUpdated = 'artifact_updated';
    case ArtifactDeleted = 'artifact_deleted';
    case ArtifactRestored = 'artifact_restored';
    case ReservationCreated = 'reservation_created';
    case ReservationReleased = 'reservation_released';
    case UsageRecalculated = 'usage_recalculated';
}
