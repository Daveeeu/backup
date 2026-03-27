<?php

namespace App\Application\Auth\Support;

use App\Models\PersonalAccessToken;
use Illuminate\Http\Request;

class RequestMachineTokenResolver
{
    public function isMachineTokenRequest(Request $request): bool
    {
        $bearerToken = $request->bearerToken();

        if (! is_string($bearerToken) || trim($bearerToken) === '' || ! str_contains($bearerToken, '|')) {
            return false;
        }

        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return false;
        }

        [$publicTokenId] = explode('|', $bearerToken, 2);
        $tokenKey = $token->getKey();

        if (! is_scalar($tokenKey) || (string) $tokenKey !== trim($publicTokenId)) {
            return false;
        }

        return $token->workspace_id !== null;
    }
}
