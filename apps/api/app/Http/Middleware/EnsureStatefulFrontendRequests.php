<?php

namespace App\Http\Middleware;

use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class EnsureStatefulFrontendRequests extends EnsureFrontendRequestsAreStateful
{
    protected function configureSecureCookieSessions(): void
    {
        config([
            'session.http_only' => config('session.http_only', true),
            'session.same_site' => config('session.same_site', 'lax'),
            'session.secure' => config('session.secure'),
            'session.partitioned' => config('session.partitioned', false),
        ]);
    }
}
