# Job Secret Fallback Retirement

## Goal

- remove the legacy `backup_jobs.payload` plaintext secret fallback in a controlled way
- keep already queued legacy jobs observable during rollout
- end in a state where agent execution secrets come only from `secret_references`

## Legacy payload scope

The deprecated plaintext fields are:

- `database_connection.password`
- `storage_target.access_key`
- `storage_target.secret_key`
- `restore_target.password`

## Runtime control

Use `BACKUP_JOB_LEGACY_SECRET_PAYLOAD_MODE`:

- `warn`: legacy payload fallback is still served for affected jobs, but every resolution is logged and audit logged
- `disabled`: legacy payload fallback is rejected with `legacy_job_secret_payload_disabled`

Recommended rollout:

1. keep `BACKUP_JOB_LEGACY_SECRET_PAYLOAD_MODE=warn`
2. run `php artisan backup-jobs:audit-legacy-secret-payloads`
3. run `php artisan backup-jobs:sanitize-legacy-secret-payloads`
4. rerun the audit and verify `affected=0`, or only manually handled blocked rows remain
5. drain, recreate, or manually fix blocked active jobs
6. switch to `BACKUP_JOB_LEGACY_SECRET_PAYLOAD_MODE=disabled`
7. monitor for `backup_job.legacy_secret_payload_resolved` events; this should drop to zero

## Sanitization behavior

- active jobs with a usable or recreatable `secret_reference`: plaintext is scrubbed and the payload is updated to reference metadata
- terminal jobs: plaintext is scrubbed without creating a new execution secret
- active jobs without a viable migration path: left untouched and reported as blocked, fail-closed once runtime mode is `disabled`

## Commands

- `php artisan backup-jobs:audit-legacy-secret-payloads`
- `php artisan backup-jobs:audit-legacy-secret-payloads --json`
- `php artisan backup-jobs:sanitize-legacy-secret-payloads`
- `php artisan backup-jobs:sanitize-legacy-secret-payloads --json`

## Operational checklist

- verify there are no remaining blocked rows before disabling fallback
- confirm agents can still resolve secrets for active jobs after sanitization
- confirm new backup and restore execution jobs store only `secret_reference` metadata
- keep `backup-jobs:prune-secret-references` scheduled so migrated secrets do not linger
- treat any new `backup_job.legacy_secret_payload_resolved` event as rollout drift

## Remaining compatibility note

- the Go agent still accepts payload-only secrets for jobs that do not have `secret_reference`
- once the backend fallback is disabled and legacy rows are sanitized, the normal path is reference-backed only
