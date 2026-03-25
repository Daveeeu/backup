<?php

namespace App\Http\Requests\Api\V1\Agents;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgentRegisterRequest extends FormRequest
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
            'registration_token' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'hostname' => ['sometimes', 'nullable', 'string', 'max:255'],
            'platform' => ['sometimes', 'nullable', 'string', 'max:255'],
            'version' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fingerprint' => ['required', 'string', 'min:16', 'max:255'],
            'key_algorithm' => ['required', 'string', Rule::in(['ed25519'])],
            'public_key' => ['required', 'string', 'max:4096'],
            'labels' => ['sometimes', 'array'],
            'labels.*' => ['string', 'max:255'],
        ];
    }
}
