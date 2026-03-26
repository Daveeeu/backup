package main

import (
	"context"
	"log/slog"
	"os"
	"os/signal"
	"syscall"

	"backup-agent/internal/config"
	"backup-agent/internal/logging"
	"backup-agent/internal/runtime"
	"backup-agent/pkg/version"
)

func main() {
	cfg, err := config.Load()
	if err != nil {
		slog.Error("configuration error", slog.Any("error", err))
		os.Exit(1)
	}

	logger, err := logging.New(cfg.LogLevel)
	if err != nil {
		slog.Error("logger configuration error", slog.Any("error", err))
		os.Exit(1)
	}

	logger.Info(
		"starting backup agent",
		slog.String("version", version.String()),
		slog.String("server_url", cfg.ServerURL),
		slog.String("health_address", cfg.HealthAddress),
		slog.String("state_dir", cfg.StateDir),
	)

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	app := runtime.New(cfg, logger)
	if err := app.Run(ctx); err != nil {
		logger.Error("agent stopped with error", slog.Any("error", err))
		os.Exit(1)
	}

	logger.Info("agent stopped cleanly")
}
