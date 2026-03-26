# Agent Runtime Dependencies

The Go agent performs logical database backups by executing native client tooling on the host where it runs. The Laravel API only stores metadata; backup files are uploaded directly from the agent to the configured S3-compatible storage target.

## Required binaries

- `pg_dump` for PostgreSQL backup jobs
- `mysqldump` for MySQL backup jobs

## Environment variables

- `AGENT_PG_DUMP_BINARY` overrides the `pg_dump` binary path
- `AGENT_MYSQLDUMP_BINARY` overrides the `mysqldump` binary path
- `AGENT_ENCRYPTION_PASSPHRASE` enables the first working encryption implementation when the backup policy requests encryption
- `AGENT_BACKUP_CONNECT_TIMEOUT`, `AGENT_BACKUP_DUMP_TIMEOUT`, `AGENT_BACKUP_PROCESS_TIMEOUT`, `AGENT_BACKUP_UPLOAD_TIMEOUT` bound the main pipeline stages

## Local Docker image

The development agent image installs:

- `postgresql-client`
- `mariadb-client`

That provides `pg_dump` and `mysqldump` inside the local compose environment.

## Host installation examples

macOS with Homebrew:

```bash
brew install postgresql@16 mariadb-client
```

Debian / Ubuntu:

```bash
sudo apt-get update
sudo apt-get install -y postgresql-client mariadb-client
```

Alpine:

```bash
apk add --no-cache postgresql-client mariadb-client
```

## Security notes

- The agent never shells out through `sh -c`; database tools are invoked via explicit argv lists.
- Database credentials are passed through temporary client config files with `0600` permissions.
- Backup files are staged in a private temp directory and cleaned after upload.
