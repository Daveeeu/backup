<?php

namespace App\Http\Requests\Api\V1\StorageTargets;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcceptManagedStorageTermsRequest extends FormRequest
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
            'accepted' => ['required', 'accepted'],
            'terms_version' => [
                'required',
                'string',
                Rule::in([(string) config('managed-storage.terms.version')]),
            ],
        ];
    }
}
