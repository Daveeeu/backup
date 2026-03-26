<?php

namespace Database\Seeders;

use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Models\LegalDocument;
use App\Models\WorkspaceFeatureConsent;
use App\Models\WorkspaceLegalAcceptance;
use Illuminate\Database\Seeder;

class LegacyManagedStorageConsentBackfillSeeder extends Seeder
{
    public function run(): void
    {
        $documents = LegalDocument::query()
            ->with('currentPublishedVersion')
            ->where('required_for_feature', PlanFeatureKey::ManagedStorageEnabled->value)
            ->get()
            ->filter(fn (LegalDocument $document): bool => $document->currentPublishedVersion !== null);

        if ($documents->isEmpty()) {
            return;
        }

        WorkspaceFeatureConsent::query()
            ->where('feature_key', PlanFeatureKey::ManagedStorageEnabled->value)
            ->orderBy('id')
            ->get()
            ->each(function (WorkspaceFeatureConsent $consent) use ($documents): void {
                foreach ($documents as $document) {
                    $version = $document->currentPublishedVersion;

                    if ($version === null) {
                        continue;
                    }

                    $exists = WorkspaceLegalAcceptance::query()
                        ->where('workspace_id', $consent->workspace_id)
                        ->where('legal_document_version_id', $version->getKey())
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    WorkspaceLegalAcceptance::query()->create([
                        'workspace_id' => $consent->workspace_id,
                        'user_id' => $consent->accepted_by_id,
                        'legal_document_id' => $document->getKey(),
                        'legal_document_version_id' => $version->getKey(),
                        'accepted_at' => $consent->accepted_at,
                        'ip_address' => $consent->ip_address,
                        'user_agent' => $consent->user_agent,
                        'metadata' => array_filter([
                            'migrated_from_feature_consent_id' => $consent->getKey(),
                            'legacy_feature_version' => $consent->feature_version,
                            'legacy_document_uri' => $consent->document_uri,
                        ]),
                        'created_at' => $consent->accepted_at ?? now(),
                        'updated_at' => $consent->accepted_at ?? now(),
                    ]);
                }
            });
    }
}
