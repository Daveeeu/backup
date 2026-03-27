<?php

namespace App\Models;

use App\Domain\Agents\Enums\AgentCredentialStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AgentIdentity extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_id',
        'agent_id',
        'key_algorithm',
        'public_key',
        'fingerprint',
        'credential_hash',
        'rotated_from_identity_id',
        'issued_at',
        'last_used_at',
        'expires_at',
        'revoked_at',
        'revocation_reason',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function rotatedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rotated_from_identity_id');
    }

    public function rotatedTo(): HasOne
    {
        return $this->hasOne(self::class, 'rotated_from_identity_id');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isSuperseded(): bool
    {
        if ($this->revoked_at !== null) {
            return $this->revocation_reason === 'rotated';
        }

        if ($this->revocation_reason === 'rotated') {
            return true;
        }

        $replacement = $this->relationLoaded('rotatedTo')
            ? $this->rotatedTo
            : $this->rotatedTo()->first();

        return $replacement !== null && $replacement->isActive();
    }

    public function status(): AgentCredentialStatus
    {
        if ($this->isExpired()) {
            return AgentCredentialStatus::Expired;
        }

        if ($this->revoked_at !== null && $this->revocation_reason !== 'rotated') {
            return AgentCredentialStatus::Revoked;
        }

        if ($this->isSuperseded()) {
            return AgentCredentialStatus::Superseded;
        }

        if ($this->revoked_at !== null) {
            return AgentCredentialStatus::Revoked;
        }

        return AgentCredentialStatus::Active;
    }
}
