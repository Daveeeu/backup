<?php

namespace App\Http\Requests\Api\V1\Restores;

use App\Http\Requests\Concerns\HasInfrastructureInputRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreRestoreJobRequest extends FormRequest
{
    use HasInfrastructureInputRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $databaseIdentifier = ['string', 'max:63', 'regex:/\A[a-zA-Z0-9_][a-zA-Z0-9_-]{0,62}\z/'];

        return [
            'backup_artifact_id' => ['required', 'string', 'size:26', 'exists:backup_artifacts,public_id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'target_name' => ['required', 'string', 'max:255'],
            'target_host' => $this->hostRules(),
            'target_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'target_database' => array_merge(['required'], $databaseIdentifier),
            'maintenance_database' => array_merge(['nullable'], $databaseIdentifier),
            'target_username' => ['required', 'string', 'max:255'],
            'target_password' => ['required', 'string', 'max:2048'],
            'target_ssl_mode' => ['nullable', 'string', 'max:64'],
            'request_note' => ['nullable', 'string', 'max:1000'],
            'confirm_fresh_database' => ['required', 'accepted'],
        ];
    }
}
