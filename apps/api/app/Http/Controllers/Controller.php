<?php

namespace App\Http\Controllers;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Models\Workspace;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

abstract class Controller
{
    use AuthorizesRequests;

    protected function currentWorkspace(Request $request): Workspace
    {
        $workspace = $this->currentWorkspaceOrNull($request);

        if ($workspace === null) {
            throw new HttpException(409, 'No active workspace selected.');
        }

        return $workspace;
    }

    protected function currentWorkspaceOrNull(Request $request): ?Workspace
    {
        $context = $request->attributes->get(CurrentWorkspaceContext::REQUEST_ATTRIBUTE);

        if ($context instanceof CurrentWorkspaceContext) {
            return $context->workspace();
        }

        return app(CurrentWorkspaceContext::class)->workspace();
    }

    protected function syncCurrentWorkspaceContext(Request $request, ?Workspace $workspace, bool $bypass = false): void
    {
        /** @var CurrentWorkspaceContext $context */
        $context = app(CurrentWorkspaceContext::class);
        $context->activate($workspace);

        if ($bypass) {
            $context->bypassScope();
        } else {
            $context->restoreScope();
        }

        $request->attributes->set(CurrentWorkspaceContext::REQUEST_ATTRIBUTE, $context);
        $request->attributes->set(CurrentWorkspaceContext::WORKSPACE_ATTRIBUTE, $workspace);
    }
}
