<?php

namespace App\Http\Requests\Api\V1\Legal;

use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkspaceLegalAcceptanceRequest extends FormRequest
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
            'feature_key' => ['required', 'string', Rule::in(array_map(
                fn (PlanFeatureKey $feature): string => $feature->value,
                PlanFeatureKey::cases(),
            ))],
            'accepted_document_version_ids' => ['required', 'array', 'min:1'],
            'accepted_document_version_ids.*' => ['integer', 'distinct', 'exists:legal_document_versions,id'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
