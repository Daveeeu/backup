<?php

namespace App\Application\Workspaces\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Services\WorkspaceStorageModeService;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateWorkspaceStorageModePreferenceAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceStorageModeService $workspaceStorageModes,
    ) {}

    public function __invoke(
        User $actor,
        Workspace $workspace,
        StorageMode $storageMode,
        Request $request,
    ): Workspace {
        return DB::transaction(function () use ($actor, $workspace, $storageMode, $request): Workspace {
            $workspace = Workspace::query()
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->workspaceStorageModes->ensureDefaultModeCanBeSelected($workspace, $storageMode);
            $workspace = $this->workspaceStorageModes->persistDefaultStorageMode($workspace, $storageMode);

            $this->auditLogService->record(
                event: 'workspace.storage_mode_preference_updated',
                actor: $actor,
                workspace: $workspace,
                auditable: $workspace,
                metadata: [
                    'default_storage_mode' => $storageMode->value,
                ],
                request: $request,
            );

            return $workspace;
        });
    }
}
