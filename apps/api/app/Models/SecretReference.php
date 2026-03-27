<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretReference extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'agent_id',
        'backup_job_id',
        'purpose',
        'schema_version',
        'secret_payload',
        'expires_at',
        'last_accessed_at',
        'access_count',
        'released_at',
    ];

    protected $hidden = [
        'secret_payload',
    ];

    protected function casts(): array
    {
        return [
            'schema_version' => 'integer',
            'secret_payload' => 'encrypted:array',
            'expires_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'access_count' => 'integer',
            'released_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function backupJob(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class);
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
