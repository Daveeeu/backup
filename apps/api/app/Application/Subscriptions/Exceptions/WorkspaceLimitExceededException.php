<?php

namespace App\Application\Subscriptions\Exceptions;

use App\Domain\Subscriptions\Enums\PlanLimitKey;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceLimitExceededException extends RuntimeException
{
    public function __construct(
        private readonly PlanLimitKey $metric,
        private readonly ?int $limit,
        private readonly int $current,
        private readonly int $requested,
        private readonly string $planCode,
        private readonly ?string $field = null,
        ?string $message = null,
        private readonly array $extraMeta = [],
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
        $field = $this->field ?? 'limit';

        return [
            $field => [$this->getMessage()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return array_merge([
            'code' => 'workspace_limit_exceeded',
            'plan_code' => $this->planCode,
            'metric' => $this->metric->value,
            'metric_label' => $this->metric->label(),
            'limit' => $this->limit,
            'current' => $this->current,
            'requested' => $this->requested,
            'upgrade_required' => true,
        ], $this->extraMeta);
    }

    private function defaultMessage(): string
    {
        $planName = strtoupper($this->planCode) === $this->planCode
            ? $this->planCode
            : ucfirst($this->planCode);

        if ($this->metric === PlanLimitKey::ArtifactRetentionDays && $this->limit !== null) {
            return sprintf(
                'The %s plan allows backup artifact retention up to %d days. The requested retention was %d days.',
                $planName,
                $this->limit,
                $this->requested,
            );
        }

        if ($this->metric === PlanLimitKey::ManagedStorageQuotaGb && $this->limit !== null) {
            return sprintf(
                'The %s plan includes up to %d GB of platform-managed storage. This workspace already uses %d GB.',
                $planName,
                $this->limit,
                $this->current,
            );
        }

        if ($this->limit === null) {
            return sprintf('The %s plan cannot accept additional %s right now.', $planName, strtolower($this->metric->label()));
        }

        return sprintf(
            'The %s plan allows up to %d %s. This workspace already uses %d.',
            $planName,
            $this->limit,
            strtolower($this->metric->label()),
            $this->current,
        );
    }
}
