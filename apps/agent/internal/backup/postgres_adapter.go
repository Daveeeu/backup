package backup

import (
	"bytes"
	"context"
	"fmt"
	"os"
	"os/exec"
	"strconv"
	"strings"
)

type PostgresAdapter struct {
	dumpBinary   string
	clientBinary string
}

func NewPostgresAdapter(dumpBinary string, clientBinary string) *PostgresAdapter {
	if strings.TrimSpace(dumpBinary) == "" {
		dumpBinary = "pg_dump"
	}

	if strings.TrimSpace(clientBinary) == "" {
		clientBinary = "psql"
	}

	return &PostgresAdapter{
		dumpBinary:   dumpBinary,
		clientBinary: clientBinary,
	}
}

func (adapter *PostgresAdapter) Driver() string {
	return "postgres"
}

func (adapter *PostgresAdapter) TestConnection(ctx context.Context, target DatabaseTarget) error {
	return adapter.runDumpCommand(ctx, target, []string{
		"--schema-only",
		"--no-owner",
		"--no-privileges",
	}, false)
}

func (adapter *PostgresAdapter) Dump(ctx context.Context, target DatabaseTarget, destinationPath string) error {
	dumpFile, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return &StepError{
			Code:      "postgres_dump_file_failed",
			Message:   "could not create PostgreSQL dump file",
			Retryable: true,
			Err:       err,
		}
	}
	defer dumpFile.Close()

	return adapter.runDumpCommand(ctx, target, []string{
		"--format=plain",
		"--no-owner",
		"--no-privileges",
	}, true, dumpFile)
}

func (adapter *PostgresAdapter) TestRestoreConnection(ctx context.Context, target RestoreTarget) error {
	return adapter.runClientCommand(
		ctx,
		target,
		[]string{"--tuples-only", "--no-align", "--command", "SELECT 1;"},
		false,
	)
}

func (adapter *PostgresAdapter) PrepareRestoreTarget(ctx context.Context, target RestoreTarget) error {
	if target.OverwriteExisting {
		return &StepError{
			Code:      "restore_overwrite_not_supported",
			Message:   "restore overwrite is disabled in this agent build; use a fresh target database",
			Retryable: false,
		}
	}

	exists, err := adapter.databaseExists(ctx, target)
	if err != nil {
		return err
	}

	if exists {
		return &StepError{
			Code:      "restore_target_exists",
			Message:   "the PostgreSQL restore target database already exists; choose a fresh database name",
			Retryable: false,
		}
	}

	return adapter.runClientCommand(
		ctx,
		target,
		[]string{"--command", "CREATE DATABASE " + postgresIdentifier(target.Database)},
		true,
	)
}

func (adapter *PostgresAdapter) Restore(ctx context.Context, target RestoreTarget, sourcePath string) error {
	if _, err := exec.LookPath(adapter.clientBinary); err != nil {
		return &StepError{
			Code:      "psql_not_found",
			Message:   "psql is required for PostgreSQL restore but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	passfilePath, err := writePostgresPassfile(
		target.Host,
		target.Port,
		target.Database,
		target.Username,
		target.Password,
	)
	if err != nil {
		return err
	}
	defer os.Remove(passfilePath)

	args := []string{
		"--host", target.Host,
		"--port", strconv.Itoa(target.Port),
		"--username", target.Username,
		"--dbname", target.Database,
		"--set", "ON_ERROR_STOP=1",
		"--single-transaction",
		"--file", sourcePath,
	}

	command := exec.CommandContext(ctx, adapter.clientBinary, args...)

	var stderr bytes.Buffer
	command.Stderr = &stderr
	command.Env = append(os.Environ(),
		"PGPASSFILE="+passfilePath,
		"PGSSLMODE="+postgresSSLMode(target.SSLMode),
	)

	if err := command.Run(); err != nil {
		return &StepError{
			Code:      "postgres_restore_failed",
			Message:   stderrString("psql restore failed", stderr.String()),
			Retryable: true,
			Err:       err,
		}
	}

	return nil
}

func (adapter *PostgresAdapter) runDumpCommand(
	ctx context.Context,
	target DatabaseTarget,
	extraArgs []string,
	retryable bool,
	stdout ...*os.File,
) error {
	if _, err := exec.LookPath(adapter.dumpBinary); err != nil {
		return &StepError{
			Code:      "pg_dump_not_found",
			Message:   "pg_dump is required but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	passfilePath, err := writePostgresPassfile(
		target.Host,
		target.Port,
		target.Database,
		target.Username,
		target.Password,
	)
	if err != nil {
		return err
	}
	defer os.Remove(passfilePath)

	args := []string{
		"--host", target.Host,
		"--port", strconv.Itoa(target.Port),
		"--username", target.Username,
		"--dbname", target.Database,
	}
	args = append(args, extraArgs...)

	command := exec.CommandContext(ctx, adapter.dumpBinary, args...)
	if len(stdout) > 0 && stdout[0] != nil {
		command.Stdout = stdout[0]
	}

	var stderr bytes.Buffer
	command.Stderr = &stderr
	command.Env = append(os.Environ(),
		"PGPASSFILE="+passfilePath,
		"PGSSLMODE="+postgresSSLMode(target.SSLMode),
	)

	if err := command.Run(); err != nil {
		return &StepError{
			Code:      "postgres_dump_failed",
			Message:   stderrString("pg_dump failed", stderr.String()),
			Retryable: retryable,
			Err:       err,
		}
	}

	return nil
}

func (adapter *PostgresAdapter) runClientCommand(
	ctx context.Context,
	target RestoreTarget,
	extraArgs []string,
	retryable bool,
) error {
	if _, err := exec.LookPath(adapter.clientBinary); err != nil {
		return &StepError{
			Code:      "psql_not_found",
			Message:   "psql is required for PostgreSQL restore but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	database := target.MaintenanceDatabase
	if strings.TrimSpace(database) == "" {
		database = postgresMaintenanceDatabase(target.Database)
	}

	passfilePath, err := writePostgresPassfile(
		target.Host,
		target.Port,
		database,
		target.Username,
		target.Password,
	)
	if err != nil {
		return err
	}
	defer os.Remove(passfilePath)

	args := []string{
		"--host", target.Host,
		"--port", strconv.Itoa(target.Port),
		"--username", target.Username,
		"--dbname", database,
		"--set", "ON_ERROR_STOP=1",
	}
	args = append(args, extraArgs...)

	command := exec.CommandContext(ctx, adapter.clientBinary, args...)

	var stderr bytes.Buffer
	command.Stderr = &stderr
	command.Env = append(os.Environ(),
		"PGPASSFILE="+passfilePath,
		"PGSSLMODE="+postgresSSLMode(target.SSLMode),
	)

	if err := command.Run(); err != nil {
		return &StepError{
			Code:      "postgres_restore_prepare_failed",
			Message:   stderrString("psql command failed", stderr.String()),
			Retryable: retryable,
			Err:       err,
		}
	}

	return nil
}

func (adapter *PostgresAdapter) databaseExists(ctx context.Context, target RestoreTarget) (bool, error) {
	if _, err := exec.LookPath(adapter.clientBinary); err != nil {
		return false, &StepError{
			Code:      "psql_not_found",
			Message:   "psql is required for PostgreSQL restore but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	database := target.MaintenanceDatabase
	if strings.TrimSpace(database) == "" {
		database = postgresMaintenanceDatabase(target.Database)
	}

	passfilePath, err := writePostgresPassfile(
		target.Host,
		target.Port,
		database,
		target.Username,
		target.Password,
	)
	if err != nil {
		return false, err
	}
	defer os.Remove(passfilePath)

	query := "SELECT 1 FROM pg_database WHERE datname = " + postgresLiteral(target.Database) + " LIMIT 1;"
	args := []string{
		"--host", target.Host,
		"--port", strconv.Itoa(target.Port),
		"--username", target.Username,
		"--dbname", database,
		"--set", "ON_ERROR_STOP=1",
		"--tuples-only",
		"--no-align",
		"--command", query,
	}

	command := exec.CommandContext(ctx, adapter.clientBinary, args...)

	var stdout bytes.Buffer
	var stderr bytes.Buffer
	command.Stdout = &stdout
	command.Stderr = &stderr
	command.Env = append(os.Environ(),
		"PGPASSFILE="+passfilePath,
		"PGSSLMODE="+postgresSSLMode(target.SSLMode),
	)

	if err := command.Run(); err != nil {
		return false, &StepError{
			Code:      "postgres_restore_prepare_failed",
			Message:   stderrString("psql command failed", stderr.String()),
			Retryable: true,
			Err:       err,
		}
	}

	return strings.TrimSpace(stdout.String()) == "1", nil
}

func writePostgresPassfile(
	host string,
	port int,
	database string,
	username string,
	password string,
) (string, error) {
	passfile, err := os.CreateTemp("", "backup-agent-pgpass-*")
	if err != nil {
		return "", &StepError{
			Code:      "postgres_passfile_write_failed",
			Message:   "could not create temporary PostgreSQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	passfilePath := passfile.Name()
	passfileContent := fmt.Sprintf("%s:%d:%s:%s:%s\n", host, port, database, username, password)

	if err := passfile.Close(); err != nil {
		return "", &StepError{
			Code:      "postgres_passfile_write_failed",
			Message:   "could not initialize temporary PostgreSQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	if err := os.WriteFile(passfilePath, []byte(passfileContent), 0o600); err != nil {
		return "", &StepError{
			Code:      "postgres_passfile_write_failed",
			Message:   "could not persist temporary PostgreSQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	return passfilePath, nil
}

func postgresSSLMode(value string) string {
	sslMode := strings.TrimSpace(strings.ToLower(value))
	if sslMode == "" {
		return "prefer"
	}

	return sslMode
}

func postgresMaintenanceDatabase(targetDatabase string) string {
	if strings.TrimSpace(targetDatabase) == "" {
		return "postgres"
	}

	return "postgres"
}

func postgresLiteral(value string) string {
	return "'" + strings.ReplaceAll(value, "'", "''") + "'"
}

func postgresIdentifier(value string) string {
	return `"` + strings.ReplaceAll(value, `"`, `""`) + `"`
}
