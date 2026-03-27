<?php

namespace App\Application\Legal\Services;

use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Domain\Legal\Enums\LegalDocumentCode;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\Workspace;
use App\Models\WorkspaceLegalAcceptance;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class WorkspaceLegalDocumentService
{
    public function __construct(
        private readonly WorkspaceQueryGuard $workspaceQueryGuard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function acceptanceStatus(
        Workspace $workspace,
        PlanFeatureKey $feature,
        bool $includeBodies = false,
    ): array {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace legal acceptance status query');
        $documents = $this->requiredDocumentsForFeature($feature);
        $versionIds = $documents
            ->map(fn (LegalDocument $document): ?int => $document->currentPublishedVersion?->getKey())
            ->filter()
            ->values()
            ->all();

        $acceptances = WorkspaceLegalAcceptance::query()
            ->forWorkspace($workspace->getKey())
            ->with('user')
            ->whereIn('legal_document_version_id', $versionIds)
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('legal_document_version_id')
            ->map(fn (\Illuminate\Support\Collection $group) => $group->first());

        $documentSummaries = $documents
            ->map(function (LegalDocument $document) use ($acceptances, $includeBodies): array {
                $version = $document->currentPublishedVersion;
                /** @var WorkspaceLegalAcceptance|null $acceptance */
                $acceptance = $version !== null ? $acceptances->get($version->getKey()) : null;

                return [
                    'code' => $document->code,
                    'required_for_feature' => $document->required_for_feature,
                    'current_version' => $version === null ? null : [
                        'id' => $version->getKey(),
                        'version' => $version->version,
                        'title' => $version->title,
                        'published_at' => $version->published_at?->toIso8601String(),
                        'body_markdown' => $includeBodies ? $version->body_markdown : null,
                        'body_html' => $includeBodies ? $version->body_html : null,
                    ],
                    'acceptance' => [
                        'accepted' => $acceptance !== null,
                        'accepted_at' => $acceptance?->accepted_at?->toIso8601String(),
                        'accepted_version' => $acceptance?->version?->version,
                        'ip_address' => $acceptance?->ip_address,
                        'user_agent' => $acceptance?->user_agent,
                        'accepted_by' => $acceptance?->user === null ? null : [
                            'id' => $acceptance->user->getKey(),
                            'name' => $acceptance->user->name,
                            'email' => $acceptance->user->email,
                        ],
                    ],
                ];
            })
            ->values();

        $missingDocumentCodes = $documentSummaries
            ->filter(fn (array $document): bool => ! (bool) data_get($document, 'acceptance.accepted'))
            ->map(fn (array $document): string => $document['code'])
            ->values()
            ->all();

        $acceptedDocuments = $documentSummaries
            ->filter(fn (array $document): bool => (bool) data_get($document, 'acceptance.accepted'))
            ->values();

        return [
            'feature_key' => $feature->value,
            'all_required_accepted' => $documents->isNotEmpty() && $missingDocumentCodes === [],
            'required_document_count' => $documentSummaries->count(),
            'accepted_document_count' => $acceptedDocuments->count(),
            'accepted_document_codes' => $acceptedDocuments
                ->map(fn (array $document): string => $document['code'])
                ->all(),
            'missing_document_codes' => $missingDocumentCodes,
            'documents' => $documentSummaries->all(),
            'last_accepted_at' => $acceptedDocuments
                ->map(fn (array $document): ?string => data_get($document, 'acceptance.accepted_at'))
                ->filter()
                ->sort()
                ->last(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function documentDetails(
        Workspace $workspace,
        string $documentCode,
        ?string $version = null,
    ): array {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace legal document lookup');
        $document = LegalDocument::query()
            ->where('code', $documentCode)
            ->first();

        if ($document === null) {
            throw new NotFoundHttpException('Legal document not found.');
        }

        $selectedVersion = $version === null
            ? $document->currentPublishedVersion()->first()
            : $document->versions()->where('version', $version)->first();

        if ($selectedVersion === null) {
            throw new NotFoundHttpException('Legal document version not found.');
        }

        $acceptance = WorkspaceLegalAcceptance::query()
            ->forWorkspace($workspace->getKey())
            ->with('user')
            ->where('legal_document_version_id', $selectedVersion->getKey())
            ->latest('accepted_at')
            ->latest('id')
            ->first();

        return [
            'code' => $document->code,
            'required_for_feature' => $document->required_for_feature,
            'current_version' => [
                'id' => $selectedVersion->getKey(),
                'version' => $selectedVersion->version,
                'title' => $selectedVersion->title,
                'published_at' => $selectedVersion->published_at?->toIso8601String(),
                'body_markdown' => $selectedVersion->body_markdown,
                'body_html' => $selectedVersion->body_html,
            ],
            'acceptance' => [
                'accepted' => $acceptance !== null,
                'accepted_at' => $acceptance?->accepted_at?->toIso8601String(),
                'accepted_version' => $acceptance?->version?->version,
                'ip_address' => $acceptance?->ip_address,
                'user_agent' => $acceptance?->user_agent,
                'accepted_by' => $acceptance?->user === null ? null : [
                    'id' => $acceptance->user->getKey(),
                    'name' => $acceptance->user->name,
                    'email' => $acceptance->user->email,
                ],
            ],
        ];
    }

    /**
     * @return Collection<int, LegalDocument>
     */
    public function requiredDocumentsForFeature(PlanFeatureKey $feature): Collection
    {
        return LegalDocument::query()
            ->with('currentPublishedVersion')
            ->where('required_for_feature', $feature->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function primaryDocumentForFeature(
        Workspace $workspace,
        PlanFeatureKey $feature,
        LegalDocumentCode $documentCode = LegalDocumentCode::ManagedStorageTerms,
    ): ?array {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace legal primary document lookup');
        $status = $this->acceptanceStatus($workspace, $feature, includeBodies: false);

        foreach ($status['documents'] as $document) {
            if (($document['code'] ?? null) === $documentCode->value) {
                return $document;
            }
        }

        return null;
    }

    /**
     * @return array<int, LegalDocumentVersion>
     */
    public function requiredCurrentVersionsForFeature(PlanFeatureKey $feature): array
    {
        return $this->requiredDocumentsForFeature($feature)
            ->map(fn (LegalDocument $document): ?LegalDocumentVersion => $document->currentPublishedVersion)
            ->filter()
            ->values()
            ->all();
    }
}
