<?php

namespace App\Application\Legal\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Legal\Services\WorkspaceLegalDocumentService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureUnavailableException;
use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Application\Subscriptions\Services\WorkspaceSubscriptionSummaryService;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Models\LegalDocumentVersion;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceLegalAcceptance;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordWorkspaceLegalAcceptancesAction
{
    public function __construct(
        private readonly WorkspaceEntitlementService $entitlements,
        private readonly WorkspaceLegalDocumentService $workspaceLegalDocuments,
        private readonly PlatformManagedStorageService $platformManagedStorage,
        private readonly WorkspaceSubscriptionSummaryService $workspaceSubscriptionSummary,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  list<int>  $acceptedDocumentVersionIds
     * @return array{
     *     acceptances: list<WorkspaceLegalAcceptance>,
     *     legal_status: array<string, mixed>,
     *     summary: array<string, mixed>,
     *     storage_target: StorageTarget|null
     * }
     */
    public function __invoke(
        User $actor,
        Workspace $workspace,
        PlanFeatureKey $feature,
        array $acceptedDocumentVersionIds,
        Request $request,
    ): array {
        return DB::transaction(function () use ($actor, $workspace, $feature, $acceptedDocumentVersionIds, $request): array {
            $workspace = $this->entitlements->lockWorkspace($workspace);

            if ($feature === PlanFeatureKey::ManagedStorageEnabled) {
                $this->entitlements->ensureManagedStorageFeatureAvailable($workspace);
            } else {
                $this->entitlements->ensureFeatureEnabled($workspace, $feature);
            }

            $versions = collect($this->workspaceLegalDocuments->requiredCurrentVersionsForFeature($feature));

            if ($versions->isEmpty()) {
                throw new WorkspaceFeatureUnavailableException(
                    feature: $feature,
                    planCode: $this->entitlements->plan($workspace)->code,
                    reason: 'legal_documents_not_published',
                    upgradeRequired: false,
                    status: 503,
                    message: 'Current legal documents are not published for this feature yet.',
                );
            }

            $this->ensureCompleteAcceptance($versions, $acceptedDocumentVersionIds);

            $acceptances = $versions
                ->map(function (LegalDocumentVersion $version) use ($actor, $workspace, $feature, $request): WorkspaceLegalAcceptance {
                    $version->loadMissing('document');

                    $acceptance = WorkspaceLegalAcceptance::query()->create([
                        'workspace_id' => $workspace->getKey(),
                        'user_id' => $actor->getKey(),
                        'legal_document_id' => $version->legal_document_id,
                        'legal_document_version_id' => $version->getKey(),
                        'accepted_at' => now(),
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'metadata' => [
                            'feature_key' => $feature->value,
                        ],
                    ]);

                    $this->auditLogService->record(
                        event: 'legal_document.accepted',
                        actor: $actor,
                        workspace: $workspace,
                        auditable: $acceptance,
                        metadata: [
                            'feature_key' => $feature->value,
                            'document_code' => $version->document->code,
                            'document_version' => $version->version,
                        ],
                        request: $request,
                    );

                    return $acceptance;
                })
                ->all();

            $storageTarget = null;

            if ($feature === PlanFeatureKey::ManagedStorageEnabled) {
                $storageTarget = $this->platformManagedStorage->ensureWorkspaceStorageTarget($workspace);

                $this->auditLogService->record(
                    event: 'managed_storage.legal_consent_completed',
                    actor: $actor,
                    workspace: $workspace,
                    auditable: $storageTarget,
                    metadata: [
                        'feature_key' => $feature->value,
                        'accepted_document_version_ids' => $versions->map->getKey()->all(),
                    ],
                    request: $request,
                );
            }

            $freshWorkspace = $workspace->fresh();

            return [
                'acceptances' => $acceptances,
                'legal_status' => $this->workspaceLegalDocuments->acceptanceStatus($freshWorkspace, $feature, includeBodies: false),
                'summary' => ($this->workspaceSubscriptionSummary)($freshWorkspace),
                'storage_target' => $storageTarget?->fresh(),
            ];
        });
    }

    /**
     * @param  Collection<int, LegalDocumentVersion>  $versions
     * @param  list<int>  $acceptedDocumentVersionIds
     */
    private function ensureCompleteAcceptance(Collection $versions, array $acceptedDocumentVersionIds): void
    {
        $required = $versions->map->getKey()->sort()->values();
        $submitted = collect($acceptedDocumentVersionIds)
            ->map(fn (int $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($required->all() === $submitted->all()) {
            return;
        }

        throw ValidationException::withMessages([
            'accepted_document_version_ids' => [
                'Accept every required current legal document version before enabling this feature.',
            ],
        ]);
    }
}
