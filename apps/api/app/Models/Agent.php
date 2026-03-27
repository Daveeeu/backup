<?php

namespace App\Models;

use App\Domain\Agents\Enums\AgentStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Agent extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'name',
        'status',
        'fingerprint',
        'hostname',
        'platform',
        'version',
        'labels',
        'metadata',
        'registered_at',
        'last_seen_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => AgentStatus::class,
            'labels' => 'array',
            'metadata' => 'array',
            'registered_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(AgentRegistration::class, 'used_by_agent_id');
    }

    public function identities(): HasMany
    {
        return $this->hasMany(AgentIdentity::class);
    }

    public function activeIdentities(): HasMany
    {
        return $this->identities()
            ->whereNull('revoked_at')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function backupPolicies(): HasMany
    {
        return $this->hasMany(BackupPolicy::class);
    }

    public function backupJobs(): HasMany
    {
        return $this->hasMany(BackupJob::class);
    }

    public function backupJobAttempts(): HasMany
    {
        return $this->hasMany(BackupJobAttempt::class);
    }

    public function backupArtifacts(): HasMany
    {
        return $this->hasMany(BackupArtifact::class);
    }

    public function restoreTargets(): HasMany
    {
        return $this->hasMany(RestoreTarget::class);
    }

    public function restoreJobs(): HasMany
    {
        return $this->hasMany(RestoreJob::class);
    }

    public function latestIdentity(): HasOne
    {
        return $this->hasOne(AgentIdentity::class)->ofMany(
            ['issued_at' => 'max'],
            fn ($query) => $query->whereNull('revoked_at')
        );
    }

    public function effectiveStatus(?CarbonInterface $referenceTime = null): AgentStatus
    {
        $referenceTime ??= now();

        if ($this->status === AgentStatus::Revoked || $this->revoked_at !== null) {
            return AgentStatus::Revoked;
        }

        if ($this->last_seen_at === null) {
            return $this->status ?? AgentStatus::Pending;
        }

        $offlineAfterSeconds = max(30, (int) config('agents.offline_after_seconds', 90));

        if ($this->last_seen_at->lt($referenceTime->copy()->subSeconds($offlineAfterSeconds))) {
            return AgentStatus::Offline;
        }

        return AgentStatus::Active;
    }
}
