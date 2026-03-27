<?php

namespace App\Models;

use App\Domain\Restores\Enums\RestoreJobStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestoreJob extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'backup_artifact_id',
        'restore_target_id',
        'agent_id',
        'execution_backup_job_id',
        'requested_by_id',
        'approved_by_id',
        'rejected_by_id',
        'status',
        'progress_percentage',
        'target_mode',
        'overwrite_existing',
        'request_note',
        'approval_note',
        'rejection_reason',
        'status_message',
        'error_message',
        'result',
        'log_excerpt',
        'requested_at',
        'approved_at',
        'rejected_at',
        'started_at',
        'completed_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RestoreJobStatus::class,
            'progress_percentage' => 'integer',
            'overwrite_existing' => 'boolean',
            'result' => 'array',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function artifact(): BelongsTo
    {
        return $this->belongsTo(BackupArtifact::class, 'backup_artifact_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(RestoreTarget::class, 'restore_target_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function executionJob(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class, 'execution_backup_job_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by_id');
    }
}
