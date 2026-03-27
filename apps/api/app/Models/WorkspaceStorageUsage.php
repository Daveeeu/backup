<?php

namespace App\Models;

use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkspaceStorageUsage extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'storage_mode',
        'used_bytes',
        'reserved_bytes',
        'deleted_bytes',
        'artifact_count',
        'reserved_artifact_count',
        'deleted_artifact_count',
        'last_recalculated_at',
    ];

    protected function casts(): array
    {
        return [
            'storage_mode' => StorageMode::class,
            'used_bytes' => 'integer',
            'reserved_bytes' => 'integer',
            'deleted_bytes' => 'integer',
            'artifact_count' => 'integer',
            'reserved_artifact_count' => 'integer',
            'deleted_artifact_count' => 'integer',
            'last_recalculated_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(StorageUsageEvent::class);
    }
}
