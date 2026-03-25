<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Auth\Actions\AuthenticateUserAction;
use App\Application\Auth\Actions\LogoutCurrentTokenAction;
use App\Application\Auth\Actions\RegisterUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\Api\V1\AuthenticatedUserResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUserAction $registerUser): JsonResponse
    {
        $result = $registerUser($request->validated(), $request);

        $result['user']->load(['memberships.workspace.currentSubscription.plan', 'currentWorkspace.currentSubscription.plan']);

        return ApiResponse::success(
            data: [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'account' => new AuthenticatedUserResource($result['user']),
            ],
            message: 'Registration completed successfully.',
            status: 201,
        );
    }

    public function login(LoginRequest $request, AuthenticateUserAction $authenticateUser): JsonResponse
    {
        $result = $authenticateUser($request->validated(), $request);

        return ApiResponse::success(
            data: [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'account' => new AuthenticatedUserResource($result['user']),
            ],
            message: 'Login successful.',
        );
    }

    public function logout(Request $request, LogoutCurrentTokenAction $logoutCurrentToken): JsonResponse
    {
        $logoutCurrentToken($request->user(), $request);

        return ApiResponse::success(
            message: 'Logout successful.',
        );
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'memberships.workspace.currentSubscription.plan',
            'currentWorkspace.currentSubscription.plan',
        ]);

        return ApiResponse::success(
            data: new AuthenticatedUserResource($user),
            message: 'Current user retrieved.',
        );
    }
}
