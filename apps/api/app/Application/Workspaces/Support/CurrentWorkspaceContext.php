<?php

namespace App\Application\Workspaces\Support;

use App\Models\Workspace;

class CurrentWorkspaceContext
{
    public const REQUEST_ATTRIBUTE = 'workspace_context';

    public const WORKSPACE_ATTRIBUTE = 'current_workspace';

    private ?Workspace $workspace = null;

    private ?int $workspaceId = null;

    private bool $scopeBypassed = false;

    private ?string $scopeBypassReason = null;

    public function activate(?Workspace $workspace): void
    {
        $this->workspace = $workspace;
        $this->workspaceId = $workspace?->getKey();
    }

    public function clear(): void
    {
        $this->activate(null);
    }

    public function workspace(): ?Workspace
    {
        return $this->workspace;
    }

    public function workspaceId(): ?int
    {
        return $this->workspaceId;
    }

    public function hasWorkspace(): bool
    {
        return $this->workspaceId !== null;
    }

    public function bypassScope(?string $reason = null): void
    {
        $this->scopeBypassed = true;
        $this->scopeBypassReason = $reason;
    }

    public function restoreScope(): void
    {
        $this->scopeBypassed = false;
        $this->scopeBypassReason = null;
    }

    public function scopeBypassed(): bool
    {
        return $this->scopeBypassed;
    }

    public function scopeBypassReason(): ?string
    {
        return $this->scopeBypassReason;
    }

    public function shouldApplyScope(): bool
    {
        return $this->workspaceId !== null && ! $this->scopeBypassed;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runWithoutScope(callable $callback, ?string $reason = null): mixed
    {
        $previousState = $this->scopeBypassed;
        $previousReason = $this->scopeBypassReason;
        $this->scopeBypassed = true;
        $this->scopeBypassReason = $reason;

        try {
            return $callback();
        } finally {
            $this->scopeBypassed = $previousState;
            $this->scopeBypassReason = $previousReason;
        }
    }
}
