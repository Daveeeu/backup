<?php

namespace App\Models;

use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageTarget extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'name',
        'source',
        'provider',
        'bucket',
        'region',
        'endpoint',
        'access_key',
        'secret_key',
        'prefix',
        'is_default',
    ];

    protected $hidden = [
        'access_key',
        'secret_key',
    ];

    protected function casts(): array
    {
        return [
            'source' => StorageTargetSource::class,
            'provider' => StorageTargetProvider::class,
            'access_key' => 'encrypted',
            'secret_key' => 'encrypted',
            'is_default' => 'boolean',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function backupArtifacts(): HasMany
    {
        return $this->hasMany(BackupArtifact::class);
    }

    public function isPlatformManaged(): bool
    {
        return $this->source === StorageTargetSource::PlatformManaged;
    }

    public function isUserProvided(): bool
    {
        return $this->source === StorageTargetSource::UserProvided;
    }
}
