<?php

namespace App\Application\Workspaces\Actions;

use App\Application\Audit\AuditLogService;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateWorkspaceAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly GenerateWorkspaceSlugAction $generateWorkspaceSlug,
    ) {}

    /**
     * @param  array{name: string}  $attributes
     */
    public function __invoke(User $user, array $attributes, Request $request): Workspace
    {
        return DB::transaction(function () use ($user, $attributes, $request): Workspace {
            $freePlan = Plan::query()
                ->where('code', (string) config('subscriptions.default_plan_code', Plan::CODE_FREE))
                ->where('is_active', true)
                ->first();

            if ($freePlan === null) {
                throw new RuntimeException('The default workspace plan is not configured.');
            }

            $workspace = Workspace::query()->create([
                'name' => trim($attributes['name']),
                'slug' => ($this->generateWorkspaceSlug)($attributes['name']),
                'settings' => [
                    'default_storage_mode' => StorageMode::CustomerManaged->value,
                ],
                'created_by' => $user->getKey(),
            ]);

            WorkspaceMember::query()->create([
                'workspace_id' => $workspace->getKey(),
                'user_id' => $user->getKey(),
                'role' => WorkspaceRole::Owner,
            ]);

            WorkspaceSubscription::query()->create([
                'workspace_id' => $workspace->getKey(),
                'plan_id' => $freePlan->getKey(),
                'status' => WorkspaceSubscriptionStatus::Active,
                'provider' => null,
                'provider_reference' => null,
                'seats' => 1,
                'current_period_start' => now(),
                'current_period_end' => now()->addMonth(),
                'trial_ends_at' => null,
                'cancel_at_period_end' => false,
                'canceled_at' => null,
                'metadata' => [],
            ]);

            $user->forceFill([
                'current_workspace_id' => $workspace->getKey(),
            ])->save();

            $workspace->load('currentSubscription.plan');

            $this->auditLogService->record(
                event: 'workspace.created',
                actor: $user,
                workspace: $workspace,
                auditable: $workspace,
                metadata: [
                    'role' => WorkspaceRole::Owner->value,
                    'plan_code' => $freePlan->code,
                ],
                request: $request,
            );

            return $workspace;
        });
    }
}
