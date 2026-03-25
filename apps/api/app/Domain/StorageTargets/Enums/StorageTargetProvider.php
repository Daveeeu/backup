<?php

namespace App\Domain\StorageTargets\Enums;

enum StorageTargetProvider: string
{
    case S3 = 's3';
    case Minio = 'minio';
}
