<?php

namespace App\Http\Requests\Api\V1\StorageTargets;

use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Http\Requests\Concerns\HasInfrastructureInputRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStorageTargetRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'provider' => ['required', 'string', Rule::in(array_column(StorageTargetProvider::cases(), 'value'))],
            'bucket' => $this->storageBucketRules(),
            'region' => ['required', 'string', 'max:120'],
            'endpoint' => ['nullable', 'url:http,https', 'max:255'],
            'access_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
