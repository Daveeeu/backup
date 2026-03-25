<?php

namespace App\Application\Workspaces\Queries;

use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Collection;

class ListWorkspaceMembersQuery
{
    /**
     * @return Collection<int, WorkspaceMember>
     */
    public function __invoke(Workspace $workspace): Collection
    {
        return $workspace->memberships()
            ->with('user')
            ->orderBy('created_at')
            ->get();
    }
}
