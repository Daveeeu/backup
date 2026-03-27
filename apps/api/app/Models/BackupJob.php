<?php

namespace App\Models;

use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BackupJob extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'backup_policy_id',
        'agent_id',
        'job_type',
        'status',
        'progress_percentage',
        'managed_storage_reserved_bytes',
        'managed_storage_reservation_source',
        'managed_storage_reserved_at',
        'managed_storage_reservation_released_at',
        'payload',
        'result',
        'status_message',
        'error_message',
        'queued_at',
        'dispatched_at',
        'started_at',
        'last_heartbeat_at',
        'completed_at',
        'failed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'job_type' => BackupJobType::class,
            'status' => BackupJobStatus::class,
            'progress_percentage' => 'integer',
            'managed_storage_reserved_bytes' => 'integer',
            'managed_storage_reserved_at' => 'datetime',
            'managed_storage_reservation_released_at' => 'datetime',
            'payload' => 'array',
            'result' => 'array',
            'queued_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'started_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(BackupPolicy::class, 'backup_policy_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(BackupJobAttempt::class);
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(BackupArtifact::class);
    }

    public function restoreJob(): HasOne
    {
        return $this->hasOne(RestoreJob::class, 'execution_backup_job_id');
    }

    public function secretReference(): HasOne
    {
        return $this->hasOne(SecretReference::class);
    }
}
