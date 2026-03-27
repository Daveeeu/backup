<?php

namespace App\Application\StorageTargets\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Infrastructure\Networking\UnsafeNetworkTargetException;
use App\Application\StorageTargets\Support\StorageTargetConnectionTester;
use App\Models\StorageTarget;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class TestStorageTargetConnectionAction
{
    public function __construct(
        private readonly StorageTargetConnectionTester $tester,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return array{message: string}
     */
    public function __invoke(User $actor, StorageTarget $storageTarget, Request $request): array
    {
        try {
            $message = ($this->tester)($storageTarget);

            $this->auditLogService->record(
                event: 'storage_target.connection_tested',
                actor: $actor,
                workspace: $storageTarget->workspace,
                auditable: $storageTarget,
                metadata: [
                    'storage_target_id' => $storageTarget->getKey(),
                    'success' => true,
                ],
                request: $request,
            );

            return [
                'message' => $message,
            ];
        } catch (Throwable $throwable) {
            $metadata = [
                'storage_target_id' => $storageTarget->getKey(),
                'success' => false,
            ];

            if ($throwable instanceof UnsafeNetworkTargetException) {
                $metadata = array_merge($metadata, $throwable->meta());
            }

            $this->auditLogService->record(
                event: 'storage_target.connection_tested',
                actor: $actor,
                workspace: $storageTarget->workspace,
                auditable: $storageTarget,
                metadata: $metadata,
                request: $request,
            );

            throw ValidationException::withMessages([
                'connection' => [$throwable->getMessage()],
            ]);
        }
    }
}
