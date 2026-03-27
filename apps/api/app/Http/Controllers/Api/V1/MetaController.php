<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'version' => 'v1',
            'platform' => [
                'tenant_header' => config('platform.tenancy.header'),
                'backup_disk' => config('platform.backups.disk'),
                'agent_heartbeat_grace_period' => config('platform.agent.heartbeat_grace_period'),
            ],
            'capabilities' => [
                'multi_tenant' => true,
                'outbound_agent' => true,
                's3_compatible_storage' => true,
                'queue_backed_orchestration' => true,
                'machine_api_tokens' => true,
            ],
        ]);
    }
}
