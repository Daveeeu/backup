package backup

import (
	"bytes"
	"context"
	"fmt"
	"os"
	"os/exec"
	"strings"
)

type MySQLAdapter struct {
	dumpBinary   string
	clientBinary string
}

func NewMySQLAdapter(dumpBinary string, clientBinary string) *MySQLAdapter {
	if strings.TrimSpace(dumpBinary) == "" {
		dumpBinary = "mysqldump"
	}

	if strings.TrimSpace(clientBinary) == "" {
		clientBinary = "mysql"
	}

	return &MySQLAdapter{
		dumpBinary:   dumpBinary,
		clientBinary: clientBinary,
	}
}

func (adapter *MySQLAdapter) Driver() string {
	return "mysql"
}

func (adapter *MySQLAdapter) TestConnection(ctx context.Context, target DatabaseTarget) error {
	return adapter.runDumpCommand(ctx, target, []string{"--no-data"}, false)
}

func (adapter *MySQLAdapter) Dump(ctx context.Context, target DatabaseTarget, destinationPath string) error {
	dumpFile, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return &StepError{
			Code:      "mysql_dump_file_failed",
			Message:   "could not create MySQL dump file",
			Retryable: true,
			Err:       err,
		}
	}
	defer dumpFile.Close()

	return adapter.runDumpCommand(ctx, target, []string{
		"--single-transaction",
		"--quick",
		"--skip-lock-tables",
		"--routines",
		"--events",
		"--triggers",
	}, true, dumpFile)
}

func (adapter *MySQLAdapter) TestRestoreConnection(ctx context.Context, target RestoreTarget) error {
	_, err := adapter.runClientCommand(
		ctx,
		target,
		[]string{"--batch", "--skip-column-names", "--execute=SELECT 1;"},
		false,
	)

	return err
}

func (adapter *MySQLAdapter) PrepareRestoreTarget(ctx context.Context, target RestoreTarget) error {
	if target.OverwriteExisting {
		return &StepError{
			Code:      "restore_overwrite_not_supported",
			Message:   "restore overwrite is disabled in this agent build; use a fresh target database",
			Retryable: false,
		}
	}

	existsOutput, err := adapter.runClientCommand(
		ctx,
		target,
		[]string{
			"--batch",
			"--skip-column-names",
			"--execute=SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = " + mysqlLiteral(target.Database) + " LIMIT 1;",
		},
		true,
	)
	if err != nil {
		return err
	}

	if strings.TrimSpace(existsOutput) != "" {
		return &StepError{
			Code:      "restore_target_exists",
			Message:   "the MySQL restore target database already exists; choose a fresh database name",
			Retryable: false,
		}
	}

	_, err = adapter.runClientCommand(
		ctx,
		target,
		[]string{"--execute=CREATE DATABASE " + mysqlIdentifier(target.Database)},
		true,
	)

	return err
}

func (adapter *MySQLAdapter) Restore(ctx context.Context, target RestoreTarget, sourcePath string) error {
	if _, err := exec.LookPath(adapter.clientBinary); err != nil {
		return &StepError{
			Code:      "mysql_client_not_found",
			Message:   "mysql is required for MySQL restore but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	defaultsFile, err := writeMySQLDefaultsFile(
		target.Host,
		target.Port,
		target.Username,
		target.Password,
	)
	if err != nil {
		return err
	}
	defer os.Remove(defaultsFile)

	sourceFile, err := os.Open(sourcePath)
	if err != nil {
		return &StepError{
			Code:      "mysql_restore_source_open_failed",
			Message:   "could not open the prepared MySQL restore SQL file",
			Retryable: true,
			Err:       err,
		}
	}
	defer sourceFile.Close()

	args := []string{"--defaults-extra-file=" + defaultsFile}
	if sslMode := mysqlDumpSSLMode(target.SSLMode); sslMode != "" {
		args = append(args, "--ssl-mode="+sslMode)
	}
	args = append(args, target.Database)

	command := exec.CommandContext(ctx, adapter.clientBinary, args...)
	command.Stdin = sourceFile

	var stderr bytes.Buffer
	command.Stderr = &stderr

	if err := command.Run(); err != nil {
		return &StepError{
			Code:      "mysql_restore_failed",
			Message:   stderrString("mysql restore failed", stderr.String()),
			Retryable: true,
			Err:       err,
		}
	}

	return nil
}

func (adapter *MySQLAdapter) runDumpCommand(
	ctx context.Context,
	target DatabaseTarget,
	extraArgs []string,
	retryable bool,
	stdout ...*os.File,
) error {
	if _, err := exec.LookPath(adapter.dumpBinary); err != nil {
		return &StepError{
			Code:      "mysqldump_not_found",
			Message:   "mysqldump is required but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	defaultsFile, err := writeMySQLDefaultsFile(
		target.Host,
		target.Port,
		target.Username,
		target.Password,
	)
	if err != nil {
		return err
	}
	defer os.Remove(defaultsFile)

	args := []string{
		"--defaults-extra-file=" + defaultsFile,
	}
	args = append(args, extraArgs...)

	if sslMode := mysqlDumpSSLMode(target.SSLMode); sslMode != "" {
		args = append(args, "--ssl-mode="+sslMode)
	}

	args = append(args, target.Database)

	command := exec.CommandContext(ctx, adapter.dumpBinary, args...)
	if len(stdout) > 0 && stdout[0] != nil {
		command.Stdout = stdout[0]
	}

	var stderr bytes.Buffer
	command.Stderr = &stderr

	if err := command.Run(); err != nil {
		return &StepError{
			Code:      "mysql_dump_failed",
			Message:   stderrString("mysqldump failed", stderr.String()),
			Retryable: retryable,
			Err:       err,
		}
	}

	return nil
}

func (adapter *MySQLAdapter) runClientCommand(
	ctx context.Context,
	target RestoreTarget,
	extraArgs []string,
	retryable bool,
) (string, error) {
	if _, err := exec.LookPath(adapter.clientBinary); err != nil {
		return "", &StepError{
			Code:      "mysql_client_not_found",
			Message:   "mysql is required for MySQL restore but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	defaultsFile, err := writeMySQLDefaultsFile(
		target.Host,
		target.Port,
		target.Username,
		target.Password,
	)
	if err != nil {
		return "", err
	}
	defer os.Remove(defaultsFile)

	args := []string{"--defaults-extra-file=" + defaultsFile}
	if sslMode := mysqlDumpSSLMode(target.SSLMode); sslMode != "" {
		args = append(args, "--ssl-mode="+sslMode)
	}

	database := strings.TrimSpace(target.MaintenanceDatabase)
	if database != "" {
		args = append(args, database)
	}
	args = append(args, extraArgs...)

	command := exec.CommandContext(ctx, adapter.clientBinary, args...)

	var stdout bytes.Buffer
	var stderr bytes.Buffer
	command.Stdout = &stdout
	command.Stderr = &stderr

	if err := command.Run(); err != nil {
		return "", &StepError{
			Code:      "mysql_restore_prepare_failed",
			Message:   stderrString("mysql command failed", stderr.String()),
			Retryable: retryable,
			Err:       err,
		}
	}

	return stdout.String(), nil
}

func writeMySQLDefaultsFile(host string, port int, username string, password string) (string, error) {
	defaults, err := os.CreateTemp("", "backup-agent-mysql-*.cnf")
	if err != nil {
		return "", &StepError{
			Code:      "mysql_defaults_file_failed",
			Message:   "could not create temporary MySQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	defaultsFile := defaults.Name()
	defaultsContent := fmt.Sprintf(
		"[client]\nuser=%s\npassword=%s\nhost=%s\nport=%d\n",
		username,
		password,
		host,
		port,
	)

	if err := defaults.Close(); err != nil {
		return "", &StepError{
			Code:      "mysql_defaults_file_failed",
			Message:   "could not initialize temporary MySQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	if err := os.WriteFile(defaultsFile, []byte(defaultsContent), 0o600); err != nil {
		return "", &StepError{
			Code:      "mysql_defaults_file_failed",
			Message:   "could not persist temporary MySQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	return defaultsFile, nil
}

func mysqlDumpSSLMode(value string) string {
	mode := strings.TrimSpace(strings.ToLower(value))

	switch mode {
	case "", "prefer":
		return "PREFERRED"
	case "disable", "disabled":
		return "DISABLED"
	case "require", "required":
		return "REQUIRED"
	case "verify-ca":
		return "VERIFY_CA"
	case "verify-identity":
		return "VERIFY_IDENTITY"
	default:
		return "PREFERRED"
	}
}

func mysqlLiteral(value string) string {
	replacer := strings.NewReplacer(`\`, `\\`, `'`, `''`)

	return "'" + replacer.Replace(value) + "'"
}

func mysqlIdentifier(value string) string {
	return "`" + strings.ReplaceAll(value, "`", "``") + "`"
}
