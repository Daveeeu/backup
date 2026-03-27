<?php

namespace App\Application\Subscriptions\Exceptions;

use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceFeatureUnavailableException extends RuntimeException
{
    public function __construct(
        private readonly PlanFeatureKey $feature,
        private readonly string $planCode,
        private readonly string $reason = 'plan_upgrade_required',
        private readonly bool $upgradeRequired = true,
        private readonly int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
        private readonly array $extraMeta = [],
        ?string $message = null,
    ) {
        parent::__construct($message ?? $this->defaultMessage());
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return [
            'feature' => [$this->getMessage()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return array_merge([
            'code' => 'workspace_feature_unavailable',
            'feature_key' => $this->feature->value,
            'feature_label' => $this->feature->label(),
            'plan_code' => $this->planCode,
            'reason' => $this->reason,
            'upgrade_required' => $this->upgradeRequired,
        ], $this->extraMeta);
    }

    private function defaultMessage(): string
    {
        $planName = strtoupper($this->planCode) === $this->planCode
            ? $this->planCode
            : ucfirst($this->planCode);

        if ($this->reason === 'service_not_configured') {
            return sprintf('%s is not configured for this environment right now.', $this->feature->label());
        }

        return sprintf('The %s plan does not include %s.', $planName, strtolower($this->feature->label()));
    }
}
