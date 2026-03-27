<?php

namespace App\Models;

use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestoreTarget extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'agent_id',
        'name',
        'driver',
        'host',
        'port',
        'maintenance_database',
        'database',
        'username',
        'password',
        'ssl_mode',
        'overwrite_existing',
        'metadata',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'driver' => DatabaseConnectionDriver::class,
            'password' => 'encrypted',
            'port' => 'integer',
            'overwrite_existing' => 'boolean',
            'metadata' => 'array',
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

    public function restoreJobs(): HasMany
    {
        return $this->hasMany(RestoreJob::class);
    }
}
