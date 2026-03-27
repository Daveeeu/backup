<?php

namespace App\Providers;

use App\Application\Infrastructure\Networking\DnsNetworkAddressResolver;
use App\Application\Infrastructure\Networking\NetworkAddressResolver;
use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\BackupPolicy;
use App\Models\DatabaseConnection;
use App\Models\PersonalAccessToken;
use App\Models\RestoreJob;
use App\Models\StorageTarget;
use App\Models\Workspace;
use App\Observers\BackupArtifactObserver;
use App\Policies\BackupArtifactPolicy;
use App\Policies\BackupJobPolicy;
use App\Policies\BackupPolicyPolicy;
use App\Policies\DatabaseConnectionPolicy;
use App\Policies\RestoreJobPolicy;
use App\Policies\StorageTargetPolicy;
use App\Policies\WorkspacePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(NetworkAddressResolver::class, DnsNetworkAddressResolver::class);
        $this->app->scoped(CurrentWorkspaceContext::class, fn () => new CurrentWorkspaceContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Gate::policy(Workspace::class, WorkspacePolicy::class);
        Gate::policy(StorageTarget::class, StorageTargetPolicy::class);
        Gate::policy(DatabaseConnection::class, DatabaseConnectionPolicy::class);
        Gate::policy(BackupPolicy::class, BackupPolicyPolicy::class);
        Gate::policy(BackupJob::class, BackupJobPolicy::class);
        Gate::policy(BackupArtifact::class, BackupArtifactPolicy::class);
        Gate::policy(RestoreJob::class, RestoreJobPolicy::class);
        BackupArtifact::observe(BackupArtifactObserver::class);

        JsonResource::withoutWrapping();

        RateLimiter::for('login', function (Request $request) {
            $key = sprintf('%s|%s', $request->ip(), (string) $request->input('email'));

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        RateLimiter::for('agent-register', function (Request $request) {
            $registrationToken = (string) $request->input('registration_token');

            return Limit::perMinute(20)->by($registrationToken !== '' ? $registrationToken : (string) $request->ip());
        });

        RateLimiter::for('agent-check-in', function (Request $request) {
            $credentialId = (string) $request->header('X-Agent-Credential-Id');

            return Limit::perMinute(120)->by($credentialId !== '' ? $credentialId : (string) $request->ip());
        });

        RateLimiter::for('agent-job-poll', function (Request $request) {
            $credentialId = (string) $request->header('X-Agent-Credential-Id');

            return Limit::perMinute(120)->by($credentialId !== '' ? $credentialId : (string) $request->ip());
        });

        RateLimiter::for('agent-job-report', function (Request $request) {
            $credentialId = (string) $request->header('X-Agent-Credential-Id');

            return Limit::perMinute(240)->by($credentialId !== '' ? $credentialId : (string) $request->ip());
        });

        RateLimiter::for('agent-credential-rotate', function (Request $request) {
            $credentialId = (string) $request->header('X-Agent-Credential-Id');

            return Limit::perMinute(
                max((int) config('agents.credential_rotate_rate_limit_per_minute', 12), 1)
            )->by($credentialId !== '' ? $credentialId : (string) $request->ip());
        });

        RateLimiter::for('resource-connection-test', function (Request $request) {
            return Limit::perMinute(20)->by((string) $request->user()?->getKey().'|'.(string) $request->ip());
        });

        RateLimiter::for('workspace-read', function (Request $request) {
            $currentToken = $request->user()?->currentAccessToken();
            $tokenKey = method_exists($currentToken, 'getKey')
                ? (string) $currentToken->getKey()
                : 'session';

            return Limit::perMinute(240)->by(sprintf(
                '%s|%s|%s',
                (string) $request->user()?->getKey(),
                $tokenKey,
                (string) $request->ip(),
            ));
        });

        RateLimiter::for('workspace-write', function (Request $request) {
            $currentToken = $request->user()?->currentAccessToken();
            $tokenKey = method_exists($currentToken, 'getKey')
                ? (string) $currentToken->getKey()
                : 'session';

            return Limit::perMinute(90)->by(sprintf(
                '%s|%s|%s',
                (string) $request->user()?->getKey(),
                $tokenKey,
                (string) $request->ip(),
            ));
        });
    }
}
