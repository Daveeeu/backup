<?php

namespace App\Http\Requests\Api\V1\Backups;

use Illuminate\Foundation\Http\FormRequest;

class StoreBackupArtifactRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'storage_provider' => ['required', 'string', 'max:32'],
            'storage_bucket' => ['required', 'string', 'max:255'],
            'storage_region' => ['nullable', 'string', 'max:255'],
            'storage_endpoint' => ['nullable', 'url:http,https', 'max:2048'],
            'storage_path' => ['required', 'string', 'max:1024'],
            'size_bytes' => ['required', 'integer', 'min:1'],
            'checksum_sha256' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/i'],
            'compression_algorithm' => ['nullable', 'string', 'max:64'],
            'encryption_algorithm' => ['nullable', 'string', 'max:64'],
            'encryption_version' => ['nullable', 'string', 'max:64'],
            'metadata' => ['sometimes', 'array'],
            'uploaded_at' => ['nullable', 'date'],
        ];
    }
}
