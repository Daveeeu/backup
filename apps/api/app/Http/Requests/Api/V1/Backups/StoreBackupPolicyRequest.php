<?php

namespace App\Http\Requests\Api\V1\Backups;

use App\Domain\Backups\Enums\BackupPolicyBackupType;
use App\Domain\Backups\Enums\BackupPolicyScheduleType;
use App\Domain\StorageAccounting\Enums\StorageMode;
use Cron\CronExpression;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBackupPolicyRequest extends FormRequest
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
        $workspaceId = $this->user()?->current_workspace_id;

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'agent_id' => [
                'required',
                'integer',
                Rule::exists('agents', 'id')->where('workspace_id', $workspaceId),
            ],
            'database_connection_id' => [
                'required',
                'integer',
                Rule::exists('database_connections', 'id')->where('workspace_id', $workspaceId),
            ],
            'storage_target_id' => [
                'required',
                'integer',
                Rule::exists('storage_targets', 'id')->where('workspace_id', $workspaceId),
            ],
            'storage_mode' => [
                'sometimes',
                'string',
                Rule::in(array_column(StorageMode::cases(), 'value')),
            ],
            'backup_type' => ['required', 'string', Rule::in(array_column(BackupPolicyBackupType::cases(), 'value'))],
            'schedule_type' => ['required', 'string', Rule::in(array_column(BackupPolicyScheduleType::cases(), 'value'))],
            'cron_expression' => [
                'nullable',
                'string',
                'max:120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->input('schedule_type') !== BackupPolicyScheduleType::Cron->value) {
                        return;
                    }

                    if (! is_string($value) || trim($value) === '') {
                        $fail('A cron expression is required for cron schedules.');

                        return;
                    }

                    if (! CronExpression::isValidExpression(trim($value))) {
                        $fail('The cron expression is invalid.');
                    }
                },
            ],
            'retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'compression_enabled' => ['sometimes', 'boolean'],
            'encryption_enabled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
