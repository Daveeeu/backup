<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupArtifact extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'backup_job_id',
        'backup_policy_id',
        'agent_id',
        'storage_target_id',
        'name',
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
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'metadata' => 'array',
            'uploaded_at' => 'datetime',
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
}
