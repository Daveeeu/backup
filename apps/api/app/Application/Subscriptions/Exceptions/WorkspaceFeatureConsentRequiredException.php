<?php

namespace App\Application\Subscriptions\Exceptions;

use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceFeatureConsentRequiredException extends RuntimeException
{
    public function __construct(
        private readonly PlanFeatureKey $feature,
        private readonly string $planCode,
        private readonly string $featureVersion,
        private readonly ?string $documentUri = null,
        ?string $message = null,
    ) {
        parent::__construct($message ?? $this->defaultMessage());
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return [
            'consent' => [$this->getMessage()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return [
            'code' => 'workspace_feature_consent_required',
            'feature_key' => $this->feature->value,
            'feature_label' => $this->feature->label(),
            'plan_code' => $this->planCode,
            'feature_version' => $this->featureVersion,
            'document_uri' => $this->documentUri,
            'upgrade_required' => false,
        ];
    }

    private function defaultMessage(): string
    {
        return sprintf(
            'Accept the current %s terms before enabling this storage mode for the workspace.',
            strtolower($this->feature->label()),
        );
    }
}
