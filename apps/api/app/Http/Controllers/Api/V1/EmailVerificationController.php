<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Audit\AuditLogService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(Request $request, int $id, string $hash): JsonResponse
    {
        /** @var User $user */
        $user = User::query()->findOrFail($id);

        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403, 'Invalid verification link.');

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();

            $this->auditLogService->record(
                event: 'auth.email_verified',
                actor: $user,
                workspace: $user->currentWorkspace,
                auditable: $user,
                request: $request,
            );
        }

        return ApiResponse::success(
            data: [
                'user' => new UserResource($user),
            ],
            message: 'Email verified successfully.',
        );
    }
}
