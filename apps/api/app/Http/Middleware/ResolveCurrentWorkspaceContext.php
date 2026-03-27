<?php

namespace App\Http\Middleware;

use App\Application\Auth\Support\RequestMachineTokenResolver;
use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Models\PersonalAccessToken;
use App\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ResolveCurrentWorkspaceContext
{
    public function __construct(
        private readonly CurrentWorkspaceContext $workspaceContext,
        private readonly RequestMachineTokenResolver $machineTokens,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $mode = 'scoped', ?string $reason = null): Response
    {
        $user = $request->user();
        $workspace = null;

        if ($user !== null) {
            $currentToken = $user->currentAccessToken();

            if ($this->machineTokens->isMachineTokenRequest($request) && $currentToken instanceof PersonalAccessToken) {
                $workspaceId = $currentToken->workspace_id;

                if ($workspaceId === null || ! $user->hasAccessToWorkspace($workspaceId)) {
                    throw new HttpException(403, 'The machine token is not bound to an accessible workspace.');
                }

                $workspace = Workspace::query()->find($workspaceId);
            } elseif ($user->current_workspace_id !== null && $user->hasAccessToWorkspace($user->current_workspace_id)) {
                $workspace = $user->currentWorkspace()->first();
            }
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
