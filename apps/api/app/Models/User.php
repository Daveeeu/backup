<?php

namespace App\Models;

use App\Domain\Platform\Enums\PlatformAccessScope;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Scopes\CurrentWorkspaceScope;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'current_workspace_id',
        'last_login_at',
        'last_login_ip',
        'platform_role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'platform_role' => PlatformRole::class,
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_recovery_codes' => 'array',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    public function accessibleMemberships(): HasMany
    {
        // User-centric access checks intentionally span all memberships.
        return $this->hasMany(WorkspaceMember::class)
            ->withoutGlobalScope(CurrentWorkspaceScope::class);
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_members')
            ->withPivot(['role', 'invited_by'])
            ->withTimestamps();
    }

    public function currentWorkspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'current_workspace_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function legalAcceptances(): HasMany
    {
        return $this->hasMany(WorkspaceLegalAcceptance::class);
    }

    public function hasAccessToWorkspace(Workspace|int $workspace): bool
    {
        return $this->roleForWorkspace($workspace) !== null;
    }

    public function roleForWorkspace(Workspace|int $workspace): ?WorkspaceRole
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->getKey() : $workspace;

        if ($this->relationLoaded('accessibleMemberships')) {
            $membership = $this->accessibleMemberships->firstWhere('workspace_id', $workspaceId);

            if ($membership !== null) {
                return $membership->role;
            }
        }

        if ($this->relationLoaded('memberships')) {
            $membership = $this->memberships->firstWhere('workspace_id', $workspaceId);

            if ($membership !== null) {
                return $membership->role;
            }
        }

        $role = $this->accessibleMemberships()
            ->where('workspace_id', $workspaceId)
            ->value('role');

        if ($role instanceof WorkspaceRole) {
            return $role;
        }

        return $role !== null ? WorkspaceRole::from($role) : null;
    }

    public function hasRoleAtLeast(Workspace|int $workspace, WorkspaceRole $role): bool
    {
        $currentRole = $this->roleForWorkspace($workspace);

        return $currentRole !== null && $currentRole->weight() >= $role->weight();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * @return list<string>
     */
    public function platformScopes(): array
    {
        return $this->platform_role?->scopes() ?? [];
    }

    public function hasPlatformAccess(): bool
    {
        return $this->platform_role !== null;
    }

    public function hasPlatformScope(string|PlatformAccessScope $scope): bool
    {
        return $this->platform_role?->hasScope($scope) ?? false;
    }

    /**
     * @param  iterable<int, string|PlatformAccessScope>  $scopes
     */
    public function hasAnyPlatformScope(iterable $scopes): bool
    {
        foreach ($scopes as $scope) {
            if ($this->hasPlatformScope($scope)) {
                return true;
            }
        }

        return false;
    }
}
