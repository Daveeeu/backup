<?php

namespace App\Models;

use App\Models\Scopes\CurrentWorkspaceScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Workspace extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'settings',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function memberships(): HasMany
    {
        // The parent workspace already defines the tenant boundary for this relation.
        return $this->hasMany(WorkspaceMember::class)
            ->withoutGlobalScope(CurrentWorkspaceScope::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_members')
            ->withPivot(['role', 'invited_by'])
            ->withTimestamps();
    }

    public function subscriptions(): HasMany
    {
        // The parent workspace already defines the tenant boundary for this relation.
        return $this->hasMany(WorkspaceSubscription::class)
            ->withoutGlobalScope(CurrentWorkspaceScope::class);
    }

    public function currentSubscription(): HasOne
    {
        // The parent workspace already defines the tenant boundary for this relation.
        return $this->hasOne(WorkspaceSubscription::class)
            ->withoutGlobalScope(CurrentWorkspaceScope::class)
            ->latestOfMany();
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }

    public function agentRegistrations(): HasMany
    {
        return $this->hasMany(AgentRegistration::class);
    }

    public function storageTargets(): HasMany
    {
        return $this->hasMany(StorageTarget::class);
    }

    public function featureConsents(): HasMany
    {
        return $this->hasMany(WorkspaceFeatureConsent::class);
    }

    public function legalAcceptances(): HasMany
    {
        return $this->hasMany(WorkspaceLegalAcceptance::class);
    }

    public function databaseConnections(): HasMany
    {
        return $this->hasMany(DatabaseConnection::class);
    }

    public function backupPolicies(): HasMany
    {
        return $this->hasMany(BackupPolicy::class);
    }

    public function backupJobs(): HasMany
    {
        return $this->hasMany(BackupJob::class);
    }

    public function backupArtifacts(): HasMany
    {
        return $this->hasMany(BackupArtifact::class);
    }

    public function storageUsages(): HasMany
    {
        return $this->hasMany(WorkspaceStorageUsage::class);
    }

    public function storageUsageEvents(): HasMany
    {
        return $this->hasMany(StorageUsageEvent::class);
    }

    public function restoreTargets(): HasMany
    {
        return $this->hasMany(RestoreTarget::class);
    }

    public function restoreJobs(): HasMany
    {
        return $this->hasMany(RestoreJob::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
