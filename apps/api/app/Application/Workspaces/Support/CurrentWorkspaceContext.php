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

    public function bypassScope(): void
    {
        $this->scopeBypassed = true;
    }

    public function restoreScope(): void
    {
        $this->scopeBypassed = false;
    }

    public function scopeBypassed(): bool
    {
        return $this->scopeBypassed;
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
    public function runWithoutScope(callable $callback): mixed
    {
        $previousState = $this->scopeBypassed;
        $this->scopeBypassed = true;

        try {
            return $callback();
        } finally {
            $this->scopeBypassed = $previousState;
        }
    }
}
