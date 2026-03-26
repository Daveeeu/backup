<?php

namespace App\Http\Requests\Api\V1\Restores;

use Illuminate\Foundation\Http\FormRequest;

class RejectRestoreJobRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
