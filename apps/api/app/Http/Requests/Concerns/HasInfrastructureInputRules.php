<?php

namespace App\Http\Requests\Concerns;

trait HasInfrastructureInputRules
{
    /**
     * @return array<int, mixed>
     */
    protected function hostRules(bool $required = true): array
    {
        return array_merge(
            [$required ? 'required' : 'nullable'],
            ['string', 'max:255', 'regex:/\A[a-zA-Z0-9][a-zA-Z0-9._:-]*\z/']
        );
    }

    /**
     * @return array<int, mixed>
     */
    protected function labelCollectionRules(): array
    {
        return ['sometimes', 'array', 'max:25'];
    }

    /**
     * @return array<int, mixed>
     */
    protected function labelValueRules(): array
    {
        return ['string', 'max:255'];
    }

    /**
     * @return array<int, mixed>
     */
    protected function storageBucketRules(): array
    {
        return ['required', 'string', 'min:3', 'max:255', 'regex:/\A[a-zA-Z0-9][a-zA-Z0-9._-]{1,254}\z/'];
    }
}
