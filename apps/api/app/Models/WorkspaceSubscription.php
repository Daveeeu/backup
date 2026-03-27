<?php

namespace App\Models;

use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceSubscription extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'plan_id',
        'status',
        'provider',
        'provider_reference',
        'seats',
        'current_period_start',
        'current_period_end',
        'trial_ends_at',
        'cancel_at_period_end',
        'canceled_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'cancel_at_period_end' => 'boolean',
            'canceled_at' => 'datetime',
            'current_period_end' => 'datetime',
            'current_period_start' => 'datetime',
            'metadata' => 'array',
            'status' => WorkspaceSubscriptionStatus::class,
            'trial_ends_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
