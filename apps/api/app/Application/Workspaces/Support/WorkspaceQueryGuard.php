<?php

namespace App\Application\Workspaces\Support;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as BaseBuilder;

class WorkspaceQueryGuard
{
    public function __construct(
        private readonly CurrentWorkspaceContext $workspaceContext,
    ) {}

    public function ensureWorkspace(
        Workspace|int|null $workspace,
        string $operation = 'workspace-scoped operation',
    ): void {
        if (! $this->workspaceContext->shouldApplyScope()) {
            return;
        }

        $workspaceId = $workspace instanceof Workspace
            ? $workspace->getKey()
            : $workspace;

        if ($workspaceId === null || $workspaceId !== $this->workspaceContext->workspaceId()) {
            throw new WorkspaceScopeViolationException(sprintf(
                'The %s crossed the active workspace boundary.',
                $operation,
            ));
        }
    }

    /**
     * @param  EloquentBuilder<*>|BaseBuilder  $query
     * @return EloquentBuilder<*>|BaseBuilder
     */
    public function applyToQuery(
        EloquentBuilder|BaseBuilder $query,
        string $workspaceColumn = 'workspace_id',
    ): EloquentBuilder|BaseBuilder {
        if (! $this->workspaceContext->shouldApplyScope()) {
            return $query;
        }

        return $query->where($workspaceColumn, $this->workspaceContext->workspaceId());
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runWithoutScope(string $reason, callable $callback): mixed
    {
        return $this->workspaceContext->runWithoutScope($callback, $reason);
    }
}
