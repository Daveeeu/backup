<?php

namespace App\Models\Concerns;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Models\Scopes\CurrentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToWorkspace
{
    protected static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new CurrentWorkspaceScope);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForWorkspace(Builder $query, int $workspaceId): Builder
    {
        return $query->withoutGlobalScope(CurrentWorkspaceScope::class)
            ->where($this->qualifyColumn('workspace_id'), $workspaceId);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function runWithoutWorkspaceScope(callable $callback, ?string $reason = null): mixed
    {
        if (! app()->bound(CurrentWorkspaceContext::class)) {
            return $callback();
        }

        return app(CurrentWorkspaceContext::class)->runWithoutScope($callback, $reason);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function runWithoutWorkspaceScopeFor(string $reason, callable $callback): mixed
    {
        return static::runWithoutWorkspaceScope($callback, $reason);
    }
}
