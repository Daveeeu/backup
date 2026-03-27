# Security Model

## Principles

- least privilege over convenience
- outbound agent communication over inbound server exposure
- metadata-only control plane for backup artifacts
- restore safety before restore speed
- server-side enforcement for tenancy, roles, and plan limits

## Identity and access

- Browser operator auth uses Laravel Sanctum stateful sessions with `httpOnly` cookies and CSRF protection.
- Non-browser auth uses explicit workspace-bound API tokens with bearer-token transport.
- Workspace context is resolved explicitly and machine tokens are pinned to one workspace.
- Authorization differentiates viewer, operator, admin, and owner roles.
- Viewers cannot create restore requests or approve dangerous operations.
- Restore approvals are limited to admin and owner roles.

## Transport and surface hardening

- API endpoints are rate-limited by operation class:
  - auth flows
  - agent registration and reporting
  - workspace reads
  - workspace writes
  - connection tests
- API responses receive baseline security headers.
- Production web and edge nginx configs add browser-facing security headers.

## Secret handling

- Laravel avoids flashing sensitive inputs into exception bags.
- Monolog context redaction masks passwords, passphrases, secrets, tokens, authorization headers, and access keys.
- Agent structured logs redact the same sensitive categories.
- Database and storage credentials are encrypted at rest in the Laravel models.

## Backup data path

- The backend never proxies or stores backup file bodies.
- Agents upload and download artifacts directly from S3-compatible storage targets.
- This applies to both customer-managed buckets and platform-managed buckets.
- The API stores only artifact metadata such as checksum, size, storage path, and encryption version.

## Platform-managed storage safeguards

- Platform-managed storage requires explicit plan entitlement.
- Subscription state can block new managed backups even when the plan remains entitled.
- Legal acceptance is versioned and workspace-scoped before activation.
- Quota is checked before dispatch and again before artifact registration.
- Retention expiry and purge reclaim storage usage through audited lifecycle events.

## Privacy posture

- Platform-managed storage means backup artifacts reside on platform-operated infrastructure. The UI states this explicitly before activation.
- Legal documents disclose placeholder retention and deletion behavior before the workspace can enable the feature.
- Acceptance history records who accepted which document version for which workspace.
- Internal admin endpoints for managed storage are separated behind platform-only scopes.

## Restore safety model

- Restore starts from an explicit artifact selection.
- Default intent is a fresh target database.
- Approval is required before the agent receives a restore job.
- Restore status, notes, and log excerpts are persisted for auditability.

## Validation and safer defaults

- Infrastructure request payloads share host, bucket, and label validation rules.
- Storage endpoints must be valid `http` or `https` URLs.
- Agent registration tokens must match the expected token format.
- Agent health defaults to loopback binding outside containerized runs.

## Residual risks to address later

- introduce stronger secret rotation workflows
- add signed artifact manifests or envelope-key based encryption rotation
- add CSP nonces if inline web scripts are introduced later
- add dedicated WAF / ingress rules in front of the production edge
- add dedicated metrics export and alert routing for managed storage capacity and purge backlog
- add a first-party machine-to-machine OAuth flow if external integrator scale outgrows workspace API tokens
