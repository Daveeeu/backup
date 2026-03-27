<?php

namespace App\Models\Scopes;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class CurrentWorkspaceScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! app()->bound(CurrentWorkspaceContext::class)) {
            return;
        }

        $workspaceContext = app(CurrentWorkspaceContext::class);

        if (! $workspaceContext->shouldApplyScope()) {
            return;
        }

        $builder->where($model->qualifyColumn('workspace_id'), $workspaceContext->workspaceId());
    }
}
