<?php

namespace App\Http\Requests\Api\V1\Backups;

use Illuminate\Foundation\Http\FormRequest;

class FailBackupJobRequest extends FormRequest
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
            'error_message' => ['required', 'string', 'max:2000'],
            'status_message' => ['nullable', 'string', 'max:255'],
            'result' => ['sometimes', 'array'],
            'retryable' => ['sometimes', 'boolean'],
        ];
    }
}
