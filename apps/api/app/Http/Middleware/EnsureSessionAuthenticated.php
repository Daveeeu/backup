<?php

namespace App\Http\Middleware;

use App\Application\Auth\Support\RequestMachineTokenResolver;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionAuthenticated
{
    public function __construct(
        private readonly RequestMachineTokenResolver $machineTokens,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $this->machineTokens->isMachineTokenRequest($request)) {
            throw new AuthorizationException('Browser session authentication is required for this endpoint.');
        }

        return $next($request);
    }
}
