<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\BackupPolicy;
use App\Models\User;
use Illuminate\Http\Request;

class DeleteBackupPolicyAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $actor, BackupPolicy $policy, Request $request): void
    {
        $this->auditLogService->record(
            event: 'backup_policy.deleted',
            actor: $actor,
            workspace: $policy->workspace,
            auditable: $policy,
            metadata: [
                'backup_policy_id' => $policy->getKey(),
                'name' => $policy->name,
            ],
            request: $request,
        );

        $policy->delete();
    }
}
