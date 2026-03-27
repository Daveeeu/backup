<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformScope
{
    /**
     * @param  list<string>  $scopes
     */
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->hasAnyPlatformScope($scopes)) {
            throw new AuthorizationException('Internal platform access is required for this endpoint.');
        }

        return $next($request);
    }
}
