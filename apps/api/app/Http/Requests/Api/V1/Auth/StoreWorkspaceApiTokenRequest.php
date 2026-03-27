<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Domain\Auth\Enums\MachineTokenAbility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkspaceApiTokenRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['required', 'string', 'distinct', Rule::in(array_map(
                static fn (MachineTokenAbility $ability): string => $ability->value,
                MachineTokenAbility::cases(),
            ))],
            'expires_in_days' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.max((int) config('api_tokens.max_expiration_days', 90), 1),
            ],
        ];
    }
}
