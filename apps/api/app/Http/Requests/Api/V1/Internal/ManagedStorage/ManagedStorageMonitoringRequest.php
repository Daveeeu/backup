<?php

namespace App\Http\Requests\Api\V1\Internal\ManagedStorage;

use Illuminate\Foundation\Http\FormRequest;

class ManagedStorageMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan' => ['sometimes', 'nullable', 'string', 'max:64', 'exists:plans,code'],
            'acceptance_status' => ['sometimes', 'nullable', 'in:accepted,pending,missing,not_required'],
            'usage_state' => ['sometimes', 'nullable', 'in:healthy,warning,exhausted,empty'],
            'retention_status' => ['sometimes', 'nullable', 'in:healthy,expiring,expired,purge_queued,purge_failed'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'window_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:90'],
        ];
    }
}
