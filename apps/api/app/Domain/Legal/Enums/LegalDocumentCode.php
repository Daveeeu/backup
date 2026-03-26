<?php

namespace App\Domain\Legal\Enums;

enum LegalDocumentCode: string
{
    case ManagedStorageTerms = 'managed_storage_terms';
    case DataProcessingNotice = 'data_processing_notice';
    case RetentionAndDeletionNotice = 'retention_and_deletion_notice';

    public function label(): string
    {
        return match ($this) {
            self::ManagedStorageTerms => 'Platform-managed storage terms',
            self::DataProcessingNotice => 'Data processing notice',
            self::RetentionAndDeletionNotice => 'Retention and deletion notice',
        };
    }
}
