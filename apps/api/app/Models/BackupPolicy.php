<?php

namespace App\Models;

use App\Domain\Backups\Enums\BackupPolicyBackupType;
use App\Domain\Backups\Enums\BackupPolicyScheduleType;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupPolicy extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'agent_id',
        'database_connection_id',
        'storage_target_id',
        'name',
        'backup_type',
        'schedule_type',
        'cron_expression',
        'retention_days',
        'compression_enabled',
        'encryption_enabled',
        'is_active',
        'last_dispatched_at',
    ];

    protected function casts(): array
    {
        return [
            'backup_type' => BackupPolicyBackupType::class,
            'schedule_type' => BackupPolicyScheduleType::class,
            'retention_days' => 'integer',
            'compression_enabled' => 'boolean',
            'encryption_enabled' => 'boolean',
            'is_active' => 'boolean',
            'last_dispatched_at' => 'datetime',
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

    public function databaseConnection(): BelongsTo
    {
        return $this->belongsTo(DatabaseConnection::class);
    }

    public function storageTarget(): BelongsTo
    {
        return $this->belongsTo(StorageTarget::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(BackupJob::class);
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(BackupArtifact::class);
    }
}
