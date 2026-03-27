<?php

namespace App\Models;

use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageAccounting\Enums\StorageUsageEventType;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorageUsageEvent extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'workspace_storage_usage_id',
        'backup_artifact_id',
        'storage_mode',
        'event_type',
        'delta_used_bytes',
        'delta_reserved_bytes',
        'delta_deleted_bytes',
        'delta_artifact_count',
        'delta_reserved_artifact_count',
        'delta_deleted_artifact_count',
        'resulting_used_bytes',
        'resulting_reserved_bytes',
        'resulting_deleted_bytes',
        'resulting_artifact_count',
        'resulting_reserved_artifact_count',
        'resulting_deleted_artifact_count',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'storage_mode' => StorageMode::class,
            'event_type' => StorageUsageEventType::class,
            'delta_used_bytes' => 'integer',
            'delta_reserved_bytes' => 'integer',
            'delta_deleted_bytes' => 'integer',
            'delta_artifact_count' => 'integer',
            'delta_reserved_artifact_count' => 'integer',
            'delta_deleted_artifact_count' => 'integer',
            'resulting_used_bytes' => 'integer',
            'resulting_reserved_bytes' => 'integer',
            'resulting_deleted_bytes' => 'integer',
            'resulting_artifact_count' => 'integer',
            'resulting_reserved_artifact_count' => 'integer',
            'resulting_deleted_artifact_count' => 'integer',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function usage(): BelongsTo
    {
        return $this->belongsTo(WorkspaceStorageUsage::class, 'workspace_storage_usage_id');
    }

    public function artifact(): BelongsTo
    {
        return $this->belongsTo(BackupArtifact::class, 'backup_artifact_id')->withTrashed();
    }
}
