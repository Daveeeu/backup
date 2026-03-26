# Security Model

## Principles

- least privilege over convenience
- outbound agent communication over inbound server exposure
- metadata-only control plane for backup artifacts
- restore safety before restore speed
- server-side enforcement for tenancy, roles, and plan limits

## Identity and access

- User auth uses Laravel Sanctum bearer tokens.
- Workspace context is resolved explicitly.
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
- Monolog context redaction masks passwords, secrets, tokens, authorization headers, and access keys.
- Agent structured logs redact the same sensitive categories.
- Database and storage credentials are encrypted at rest in the Laravel models.

## Backup data path

- The backend never proxies or stores backup file bodies.
- Agents upload and download artifacts directly from user-owned S3 or MinIO targets.
- The API stores only artifact metadata such as checksum, size, storage path, and encryption version.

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
