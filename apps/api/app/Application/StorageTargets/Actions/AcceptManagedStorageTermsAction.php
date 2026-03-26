<?php

namespace App\Application\StorageTargets\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceFeatureConsent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AcceptManagedStorageTermsAction
{
    public function __construct(
        private readonly WorkspaceEntitlementService $entitlements,
        private readonly PlatformManagedStorageService $platformManagedStorage,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return array{consent: WorkspaceFeatureConsent, storage_target: StorageTarget}
     */
    public function __invoke(User $actor, Workspace $workspace, string $termsVersion, Request $request): array
    {
        return DB::transaction(function () use ($actor, $workspace, $termsVersion, $request): array {
            $workspace = $this->entitlements->lockWorkspace($workspace);
            $this->entitlements->ensureManagedStorageFeatureAvailable($workspace);

            $consent = WorkspaceFeatureConsent::query()->updateOrCreate(
                [
                    'workspace_id' => $workspace->getKey(),
                    'feature_key' => PlanFeatureKey::ManagedStorageEnabled->value,
                ],
                [
                    'feature_version' => $termsVersion,
                    'accepted_by_id' => $actor->getKey(),
                    'accepted_at' => now(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'document_uri' => $this->platformManagedStorage->termsDocumentUri(),
                    'metadata' => [
                        'feature_label' => PlanFeatureKey::ManagedStorageEnabled->label(),
                    ],
                ],
            );

            $storageTarget = $this->platformManagedStorage->ensureWorkspaceStorageTarget($workspace);

            $this->auditLogService->record(
                event: 'managed_storage.terms_accepted',
                actor: $actor,
                workspace: $workspace,
                auditable: $consent,
                metadata: [
                    'feature_key' => PlanFeatureKey::ManagedStorageEnabled->value,
                    'feature_version' => $termsVersion,
                    'storage_target_id' => $storageTarget->getKey(),
                ],
                request: $request,
            );

            return [
                'consent' => $consent->fresh('acceptedBy'),
                'storage_target' => $storageTarget->fresh(),
            ];
        });
    }
}
