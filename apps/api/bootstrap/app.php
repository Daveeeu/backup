<?php

use App\Application\Agents\Exceptions\AgentCredentialException;
use App\Application\Agents\Exceptions\AgentCredentialManagementException;
use App\Application\Secrets\Exceptions\JobSecretUnavailableException;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureConsentRequiredException;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureUnavailableException;
use App\Application\Subscriptions\Exceptions\WorkspaceLimitExceededException;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureMachineTokenAbilities;
use App\Http\Middleware\EnsurePlatformScope;
use App\Http\Middleware\EnsureSessionAuthenticated;
use App\Http\Middleware\EnsureStatefulFrontendRequests;
use App\Http\Middleware\ResolveCurrentWorkspaceContext;
use App\Support\Http\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();
        $middleware->api(replace: [
            EnsureFrontendRequestsAreStateful::class => EnsureStatefulFrontendRequests::class,
        ]);
        $middleware->append(AddSecurityHeaders::class);
        $middleware->alias([
            'machine.scope' => EnsureMachineTokenAbilities::class,
            'platform.scope' => EnsurePlatformScope::class,
            'session.auth' => EnsureSessionAuthenticated::class,
            'workspace.context' => ResolveCurrentWorkspaceContext::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash([
            'password',
            'password_confirmation',
            'target_password',
            'access_key',
            'secret_key',
            'secret_payload',
            'registration_token',
            'authorization',
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $exception) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            return ApiResponse::error(
                message: 'The given data was invalid.',
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                errors: $exception->errors(),
            );
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage() !== '' ? $exception->getMessage() : 'Unauthenticated.',
                status: Response::HTTP_UNAUTHORIZED,
            );
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                status: Response::HTTP_FORBIDDEN,
            );
        });

        $exceptions->render(function (WorkspaceLimitExceededException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage(),
                status: $exception->status(),
                errors: $exception->errors(),
                meta: $exception->meta(),
            );
        });

        $exceptions->render(function (WorkspaceFeatureUnavailableException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage(),
                status: $exception->status(),
                errors: $exception->errors(),
                meta: $exception->meta(),
            );
        });

        $exceptions->render(function (WorkspaceFeatureConsentRequiredException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage(),
                status: $exception->status(),
                errors: $exception->errors(),
                meta: $exception->meta(),
            );
        });

        $exceptions->render(function (JobSecretUnavailableException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage(),
                status: $exception->status(),
                meta: $exception->meta(),
            );
        });

        $exceptions->render(function (AgentCredentialException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage(),
                status: $exception->status(),
                errors: $exception->errors(),
                meta: $exception->meta(),
            );
        });

        $exceptions->render(function (AgentCredentialManagementException $exception, Request $request) {
            return ApiResponse::error(
                message: $exception->getMessage(),
                status: $exception->status(),
                errors: $exception->errors(),
                meta: $exception->meta(),
            );
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            $message = $exception->getMessage() !== ''
                ? $exception->getMessage()
                : Response::$statusTexts[$exception->getStatusCode()];

            return ApiResponse::error(
                message: $message,
                status: $exception->getStatusCode(),
            );
        });

        $exceptions->render(function (Throwable $exception, Request $request) {
            report($exception);

            return ApiResponse::error(
                message: 'The server was unable to process the request.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                meta: config('app.debug')
                    ? [
                        'exception' => $exception::class,
                    ]
                    : [],
            );
        });
    })->create();
