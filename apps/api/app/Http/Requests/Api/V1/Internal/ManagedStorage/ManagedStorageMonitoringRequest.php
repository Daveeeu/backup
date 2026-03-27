<?php

namespace App\Http\Requests\Api\V1\Internal\ManagedStorage;

use App\Domain\ManagedStorage\Enums\ManagedStorageRetentionState;
use App\Domain\ManagedStorage\Enums\ManagedStorageUsageState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'usage_state' => ['sometimes', 'nullable', Rule::enum(ManagedStorageUsageState::class)],
            'retention_status' => ['sometimes', 'nullable', Rule::enum(ManagedStorageRetentionState::class)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'window_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:90'],
        ];
    }
}
