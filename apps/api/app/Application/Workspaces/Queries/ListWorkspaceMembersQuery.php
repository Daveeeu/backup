<?php

namespace App\Application\Workspaces\Queries;

use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Collection;

class ListWorkspaceMembersQuery
{
    public function __construct(
        private readonly WorkspaceQueryGuard $workspaceQueryGuard,
    ) {}

    /**
     * @return Collection<int, WorkspaceMember>
     */
    public function __invoke(Workspace $workspace): Collection
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace member listing');

        return WorkspaceMember::query()
            ->forWorkspace($workspace->getKey())
            ->with('user')
            ->orderBy('created_at')
            ->get();
    }
}
