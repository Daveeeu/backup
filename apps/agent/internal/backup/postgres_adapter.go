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
	binary string
}

func NewPostgresAdapter(binary string) *PostgresAdapter {
	if strings.TrimSpace(binary) == "" {
		binary = "pg_dump"
	}

	return &PostgresAdapter{
		binary: binary,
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

func (adapter *PostgresAdapter) runDumpCommand(
	ctx context.Context,
	target DatabaseTarget,
	extraArgs []string,
	retryable bool,
	stdout ...*os.File,
) error {
	if _, err := exec.LookPath(adapter.binary); err != nil {
		return &StepError{
			Code:      "pg_dump_not_found",
			Message:   "pg_dump is required but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	passfile, err := os.CreateTemp("", "backup-agent-pgpass-*")
	if err != nil {
		return &StepError{
			Code:      "postgres_passfile_write_failed",
			Message:   "could not create temporary PostgreSQL credential file",
			Retryable: true,
			Err:       err,
		}
	}
	passfilePath := passfile.Name()
	passfileContent := fmt.Sprintf(
		"%s:%d:%s:%s:%s\n",
		target.Host,
		target.Port,
		target.Database,
		target.Username,
		target.Password,
	)

	if err := passfile.Close(); err != nil {
		return &StepError{
			Code:      "postgres_passfile_write_failed",
			Message:   "could not initialize temporary PostgreSQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	if err := os.WriteFile(passfilePath, []byte(passfileContent), 0o600); err != nil {
		return &StepError{
			Code:      "postgres_passfile_write_failed",
			Message:   "could not persist temporary PostgreSQL credential file",
			Retryable: true,
			Err:       err,
		}
	}
	defer os.Remove(passfilePath)

	args := []string{
		"--host", target.Host,
		"--port", strconv.Itoa(target.Port),
		"--username", target.Username,
		"--dbname", target.Database,
	}
	args = append(args, extraArgs...)

	command := exec.CommandContext(ctx, adapter.binary, args...)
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

func postgresSSLMode(value string) string {
	sslMode := strings.TrimSpace(strings.ToLower(value))
	if sslMode == "" {
		return "prefer"
	}

	return sslMode
}
