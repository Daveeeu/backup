<?php

namespace App\Http\Requests\Api\V1\Agents;

use App\Http\Requests\Concerns\HasInfrastructureInputRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgentRegisterRequest extends FormRequest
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
        return [
            'registration_token' => ['required', 'string', 'max:255', 'regex:/\Aagtreg_[A-Z0-9]{26}\.[A-Za-z0-9]+\z/'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'hostname' => array_merge(['sometimes'], $this->hostRules(false)),
            'platform' => ['sometimes', 'nullable', 'string', 'max:255'],
            'version' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fingerprint' => ['required', 'string', 'min:16', 'max:255'],
            'key_algorithm' => ['required', 'string', Rule::in(['ed25519'])],
            'public_key' => ['required', 'string', 'max:4096', 'regex:/\A[A-Za-z0-9+\/=]+\z/'],
            'labels' => $this->labelCollectionRules(),
            'labels.*' => $this->labelValueRules(),
        ];
    }
}
