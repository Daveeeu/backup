<?php

namespace App\Http\Middleware;

use App\Application\Auth\Support\RequestMachineTokenResolver;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMachineTokenAbilities
{
    public function __construct(
        private readonly RequestMachineTokenResolver $machineTokens,
    ) {}

    /**
     * @param  list<string>  $abilities
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user === null || ! $this->machineTokens->isMachineTokenRequest($request) || ! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        if ($abilities === [] || $token->can('*')) {
            return $next($request);
        }

        foreach ($abilities as $ability) {
            if ($token->can($ability)) {
                return $next($request);
            }
        }

        throw new AuthorizationException('The machine token does not include the required API scope.');
    }
}
