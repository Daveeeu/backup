<?php

namespace App\Http\Requests\Api\V1\Backups;

use Illuminate\Foundation\Http\FormRequest;

class CompleteBackupJobRequest extends FormRequest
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
            'status_message' => ['nullable', 'string', 'max:255'],
            'result' => ['sometimes', 'array'],
        ];
    }
}
