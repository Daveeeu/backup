<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentRegistration extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'created_by',
        'used_by_agent_id',
        'name',
        'token_hash',
        'expires_at',
        'used_at',
        'last_used_ip',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usedByAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'used_by_agent_id');
    }
}
