<?php

namespace Database\Seeders;

use App\Domain\Legal\Enums\LegalDocumentCode;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Models\LegalDocument;
use Illuminate\Database\Seeder;

class LegalDocumentSeeder extends Seeder
{
    public function run(): void
    {
        $version = '2026-03-managed-storage-v1';
        $publishedAt = now()->startOfDay();

        foreach ($this->documents() as $index => $document) {
            $record = LegalDocument::query()->updateOrCreate(
                [
                    'code' => $document['code'],
                ],
                [
                    'required_for_feature' => PlanFeatureKey::ManagedStorageEnabled->value,
                    'sort_order' => ($index + 1) * 10,
                ],
            );

            $record->versions()->updateOrCreate(
                [
                    'version' => $version,
                ],
                [
                    'title' => $document['title'],
                    'body_markdown' => $document['body_markdown'],
                    'body_html' => $document['body_html'],
                    'published_at' => $publishedAt,
                ],
            );
        }
    }

    /**
     * @return list<array{code: string, title: string, body_markdown: string, body_html: string}>
     */
    private function documents(): array
    {
        return [
            [
                'code' => LegalDocumentCode::ManagedStorageTerms->value,
                'title' => 'Platform-managed storage terms',
                'body_markdown' => <<<'MARKDOWN'
# Platform-managed storage terms

This placeholder document explains the technical scope of the platform-managed backup storage tier.

## What this covers

- The platform stores encrypted backup artifacts on operator-managed object storage.
- The Laravel API stores metadata only and does not proxy artifact data.
- Workspace operators remain responsible for choosing suitable retention windows and source systems.

## Operator responsibilities

- Review workspace retention defaults before activating managed storage.
- Confirm that the selected plan and quota fit the workspace data profile.
- Use restore approvals before writing data back into any environment.

## Placeholder notice

This is a seeded sample text for technical integration only. Replace it with approved legal content before production rollout.
MARKDOWN,
                'body_html' => <<<'HTML'
<h1>Platform-managed storage terms</h1>
<p>This placeholder document explains the technical scope of the platform-managed backup storage tier.</p>
<h2>What this covers</h2>
<ul>
  <li>The platform stores encrypted backup artifacts on operator-managed object storage.</li>
  <li>The Laravel API stores metadata only and does not proxy artifact data.</li>
  <li>Workspace operators remain responsible for choosing suitable retention windows and source systems.</li>
</ul>
<h2>Operator responsibilities</h2>
<ul>
  <li>Review workspace retention defaults before activating managed storage.</li>
  <li>Confirm that the selected plan and quota fit the workspace data profile.</li>
  <li>Use restore approvals before writing data back into any environment.</li>
</ul>
<h2>Placeholder notice</h2>
<p>This is a seeded sample text for technical integration only. Replace it with approved legal content before production rollout.</p>
HTML,
            ],
            [
                'code' => LegalDocumentCode::DataProcessingNotice->value,
                'title' => 'Data processing notice',
                'body_markdown' => <<<'MARKDOWN'
# Data processing notice

This placeholder notice describes how workspace backup metadata and managed-storage artifacts are processed.

## Technical processing scope

- Backup artifact metadata is stored in the platform control plane.
- Artifact files are stored in object storage assigned to the managed storage tier.
- Acceptance events are logged with workspace, operator, version, timestamp and request context.

## Placeholder notice

This text is an implementation scaffold, not legal advice. Replace it with reviewed policy language before launch.
MARKDOWN,
                'body_html' => <<<'HTML'
<h1>Data processing notice</h1>
<p>This placeholder notice describes how workspace backup metadata and managed-storage artifacts are processed.</p>
<h2>Technical processing scope</h2>
<ul>
  <li>Backup artifact metadata is stored in the platform control plane.</li>
  <li>Artifact files are stored in object storage assigned to the managed storage tier.</li>
  <li>Acceptance events are logged with workspace, operator, version, timestamp and request context.</li>
</ul>
<h2>Placeholder notice</h2>
<p>This text is an implementation scaffold, not legal advice. Replace it with reviewed policy language before launch.</p>
HTML,
            ],
            [
                'code' => LegalDocumentCode::RetentionAndDeletionNotice->value,
                'title' => 'Retention and deletion notice',
                'body_markdown' => <<<'MARKDOWN'
# Retention and deletion notice

This placeholder notice explains how retention and purge scheduling behave for platform-managed artifacts.

## Lifecycle behavior

- Backup policies define retention windows for new artifacts.
- Expired managed-storage artifacts can be scheduled for purge and soft-deleted in metadata first.
- Usage accounting tracks both active and deleted artifact bytes for auditability and future billing models.

## Placeholder notice

This seeded sample is provided for product workflow development only. Legal teams must replace it with approved text.
MARKDOWN,
                'body_html' => <<<'HTML'
<h1>Retention and deletion notice</h1>
<p>This placeholder notice explains how retention and purge scheduling behave for platform-managed artifacts.</p>
<h2>Lifecycle behavior</h2>
<ul>
  <li>Backup policies define retention windows for new artifacts.</li>
  <li>Expired managed-storage artifacts can be scheduled for purge and soft-deleted in metadata first.</li>
  <li>Usage accounting tracks both active and deleted artifact bytes for auditability and future billing models.</li>
</ul>
<h2>Placeholder notice</h2>
<p>This seeded sample is provided for product workflow development only. Legal teams must replace it with approved text.</p>
HTML,
            ],
        ];
    }
}
