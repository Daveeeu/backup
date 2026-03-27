<?php

namespace App\Models;

use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BackupArtifact extends Model
{
    use BelongsToWorkspace;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'backup_job_id',
        'backup_policy_id',
        'agent_id',
        'storage_target_id',
        'name',
        'storage_source',
        'storage_mode',
        'storage_provider',
        'storage_bucket',
        'storage_region',
        'storage_endpoint',
        'storage_path',
        'size_bytes',
        'checksum_sha256',
        'compression_algorithm',
        'encryption_algorithm',
        'encryption_version',
        'metadata',
        'uploaded_at',
        'retention_days',
        'retention_expires_at',
        'purge_scheduled_at',
        'purge_status',
        'purge_attempts',
        'purge_requested_at',
        'purged_at',
        'purge_last_error',
        'deleted_at',
        'deletion_reason',
    ];

    protected function casts(): array
    {
        return [
            'storage_mode' => StorageMode::class,
            'size_bytes' => 'integer',
            'metadata' => 'array',
            'uploaded_at' => 'datetime',
            'retention_days' => 'integer',
            'retention_expires_at' => 'datetime',
            'purge_scheduled_at' => 'datetime',
            'purge_status' => BackupArtifactPurgeStatus::class,
            'purge_attempts' => 'integer',
            'purge_requested_at' => 'datetime',
            'purged_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class, 'backup_job_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(BackupPolicy::class, 'backup_policy_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function storageTarget(): BelongsTo
    {
        return $this->belongsTo(StorageTarget::class);
    }

    public function restoreJobs(): HasMany
    {
        return $this->hasMany(RestoreJob::class);
    }

    public function storageUsageEvents(): HasMany
    {
        return $this->hasMany(StorageUsageEvent::class);
    }

    public function isPlatformManaged(): bool
    {
        return $this->storage_mode === StorageMode::PlatformManaged;
    }

    public function isExpired(): bool
    {
        return $this->retention_expires_at !== null && $this->retention_expires_at->lte(now());
    }
}
