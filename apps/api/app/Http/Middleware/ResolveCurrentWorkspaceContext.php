<?php

namespace App\Http\Middleware;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCurrentWorkspaceContext
{
    public function __construct(
        private readonly CurrentWorkspaceContext $workspaceContext,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $mode = 'scoped', ?string $reason = null): Response
    {
        $user = $request->user();
        $workspace = null;

        if ($user !== null && $user->current_workspace_id !== null && $user->hasAccessToWorkspace($user->current_workspace_id)) {
            $workspace = $user->currentWorkspace()->first();
        }

        $this->workspaceContext->activate($workspace);

        if ($mode === 'bypass') {
            $this->workspaceContext->bypassScope($reason ?? 'route_middleware_bypass');
        }

        $request->attributes->set(CurrentWorkspaceContext::REQUEST_ATTRIBUTE, $this->workspaceContext);
        $request->attributes->set(CurrentWorkspaceContext::WORKSPACE_ATTRIBUTE, $workspace);

        return $next($request);
    }
}
