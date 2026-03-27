<?php

namespace Tests\Unit\Application\Workspaces;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Application\Workspaces\Support\WorkspaceScopeViolationException;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceQueryGuardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_it_rejects_workspace_mismatches_when_the_context_is_active(): void
    {
        $guard = app(WorkspaceQueryGuard::class);
        $currentWorkspace = $this->createWorkspace('Current Workspace');
        $otherWorkspace = $this->createWorkspace('Other Workspace');

        app(CurrentWorkspaceContext::class)->activate($currentWorkspace);

        $this->expectException(WorkspaceScopeViolationException::class);
        $this->expectExceptionMessage('workspace summary query crossed the active workspace boundary.');

        $guard->ensureWorkspace($otherWorkspace, 'workspace summary query');
    }

    public function test_it_can_apply_the_current_workspace_constraint_to_manual_queries(): void
    {
        $guard = app(WorkspaceQueryGuard::class);
        $workspace = $this->createWorkspace('Guarded Workspace');

        app(CurrentWorkspaceContext::class)->activate($workspace);

        $query = $guard->applyToQuery(Workspace::query(), 'id');

        $this->assertStringContainsString('"id" = ?', $query->toSql());
        $this->assertSame([$workspace->getKey()], $query->getBindings());
    }

    private function createWorkspace(string $name): Workspace
    {
        $user = User::factory()->create();

        return Workspace::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'created_by' => $user->getKey(),
        ]);
    }
}
