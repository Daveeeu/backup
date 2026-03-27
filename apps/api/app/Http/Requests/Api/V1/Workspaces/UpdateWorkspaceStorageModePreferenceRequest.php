<?php

namespace App\Http\Requests\Api\V1\Workspaces;

use App\Domain\StorageAccounting\Enums\StorageMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkspaceStorageModePreferenceRequest extends FormRequest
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
            'storage_mode' => [
                'required',
                'string',
                Rule::in(array_column(StorageMode::cases(), 'value')),
            ],
        ];
    }
}
