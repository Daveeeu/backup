<?php

namespace App\Models;

use App\Domain\Backups\Enums\BackupJobStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupJobAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'backup_job_id',
        'agent_id',
        'attempt_number',
        'status',
        'progress_percentage',
        'status_message',
        'result',
        'error_message',
        'started_at',
        'last_heartbeat_at',
        'completed_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => BackupJobStatus::class,
            'progress_percentage' => 'integer',
            'result' => 'array',
            'started_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class, 'backup_job_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
