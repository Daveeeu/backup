# Restore Flow

## Safety-first intent

Restore is treated as a more dangerous workflow than backup.

- default target mode is fresh-database restore
- approval is mandatory before execution
- the UI explicitly warns against production overwrite assumptions

## Request and approval path

1. An operator opens the backup artifact inventory.
2. The operator selects an artifact and submits restore target details.
3. The API stores a `requested` restore job and audit event.
4. An admin or owner approves or rejects the request.
5. On approval, the backend creates an agent execution job and transitions the restore state to `approved`.

## Agent execution pipeline

1. `connect`
   - verify storage connectivity and target database reachability
2. `download`
   - fetch artifact directly from S3 / MinIO
3. `integrity`
   - verify checksum before using the artifact
4. `decrypt`
   - reverse the configured encryption step when present
5. `decompress`
   - unpack the staged archive
6. `prepare_target`
   - create or validate the fresh target database
7. `restore`
   - PostgreSQL via `psql`
   - MySQL via `mysql`
8. `cleanup`
   - remove temporary local files

## States

- `requested`
- `approved`
- `running`
- `succeeded`
- `failed`
- `rejected`

## Auditability

Restore records keep:

- request note
- approval note or rejection reason
- status message
- progress percentage
- concise log excerpt
- actor references for requester, approver, and rejector

## Important boundaries

- the backend does not stream artifact bytes
- overwrite-style restore is not the default path
- viewer role cannot trigger restore operations
