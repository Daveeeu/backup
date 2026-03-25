<?php

namespace App\Application\StorageTargets\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\StorageTarget;
use App\Models\User;
use Illuminate\Http\Request;

class DeleteStorageTargetAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $actor, StorageTarget $storageTarget, Request $request): void
    {
        $this->auditLogService->record(
            event: 'storage_target.deleted',
            actor: $actor,
            workspace: $storageTarget->workspace,
            auditable: $storageTarget,
            metadata: [
                'storage_target_id' => $storageTarget->getKey(),
                'provider' => $storageTarget->provider->value,
                'bucket' => $storageTarget->bucket,
            ],
            request: $request,
        );

        $storageTarget->delete();
    }
}
