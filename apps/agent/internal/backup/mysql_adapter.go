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
	binary string
}

func NewMySQLAdapter(binary string) *MySQLAdapter {
	if strings.TrimSpace(binary) == "" {
		binary = "mysqldump"
	}

	return &MySQLAdapter{
		binary: binary,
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

func (adapter *MySQLAdapter) runDumpCommand(
	ctx context.Context,
	target DatabaseTarget,
	extraArgs []string,
	retryable bool,
	stdout ...*os.File,
) error {
	if _, err := exec.LookPath(adapter.binary); err != nil {
		return &StepError{
			Code:      "mysqldump_not_found",
			Message:   "mysqldump is required but was not found in PATH",
			Retryable: false,
			Err:       err,
		}
	}

	defaults, err := os.CreateTemp("", "backup-agent-mysqldump-*.cnf")
	if err != nil {
		return &StepError{
			Code:      "mysql_defaults_file_failed",
			Message:   "could not create temporary MySQL credential file",
			Retryable: true,
			Err:       err,
		}
	}
	defaultsFile := defaults.Name()
	defaultsContent := fmt.Sprintf(
		"[client]\nuser=%s\npassword=%s\nhost=%s\nport=%d\n",
		target.Username,
		target.Password,
		target.Host,
		target.Port,
	)

	if err := defaults.Close(); err != nil {
		return &StepError{
			Code:      "mysql_defaults_file_failed",
			Message:   "could not initialize temporary MySQL credential file",
			Retryable: true,
			Err:       err,
		}
	}

	if err := os.WriteFile(defaultsFile, []byte(defaultsContent), 0o600); err != nil {
		return &StepError{
			Code:      "mysql_defaults_file_failed",
			Message:   "could not persist temporary MySQL credential file",
			Retryable: true,
			Err:       err,
		}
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

	command := exec.CommandContext(ctx, adapter.binary, args...)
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
