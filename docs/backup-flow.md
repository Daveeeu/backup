# Backup Flow

## Request path

1. An operator defines a database connection, storage target, and backup policy.
2. The API enforces workspace role and free-plan limits.
3. A backup job is queued for the assigned agent.
4. The agent polls the control plane and claims the queued job.

## Agent execution pipeline

1. `connect`
   - validate database reachability
   - validate storage target reachability
2. `dump`
   - PostgreSQL via `pg_dump`
   - MySQL via `mysqldump`
3. `compress`
   - gzip output into a staged artifact
4. `encrypt`
   - first working encryption path when enabled and passphrase is configured
5. `checksum`
   - calculate SHA-256 for the final artifact payload
6. `upload`
   - push directly into user-provided S3 / MinIO storage
7. `cleanup`
   - remove temporary local files

## Metadata round-trip

After upload the agent reports:

- storage provider
- bucket
- region
- endpoint
- object path
- size
- checksum
- compression algorithm
- encryption algorithm and version
- upload timestamp

The backend stores the metadata in `backup_artifacts` and associates it with the source job.

## Failure behavior

- job steps emit structured progress updates
- retryable control-plane errors are treated separately from local workflow failures
- local temp files are cleaned in a best-effort final step
- artifact registration failure marks the job as failed even if upload already succeeded
