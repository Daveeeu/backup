<?php

namespace App\Http\Requests\Api\V1\Agents;

use App\Http\Requests\Concerns\HasInfrastructureInputRules;
use Illuminate\Foundation\Http\FormRequest;

class AgentCheckInRequest extends FormRequest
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
            'hostname' => array_merge(['sometimes'], $this->hostRules(false)),
            'platform' => ['sometimes', 'nullable', 'string', 'max:255'],
            'version' => ['sometimes', 'nullable', 'string', 'max:120'],
            'labels' => $this->labelCollectionRules(),
            'labels.*' => $this->labelValueRules(),
        ];
    }
}
