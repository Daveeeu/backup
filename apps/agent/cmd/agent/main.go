package main

import (
	"context"
	"log"
	"os"
	"os/signal"
	"syscall"

	"backup-agent/internal/config"
	"backup-agent/internal/runtime"
	"backup-agent/pkg/version"
)

func main() {
	logger := log.New(os.Stdout, "agent ", log.LstdFlags|log.LUTC)

	cfg, err := config.Load()
	if err != nil {
		logger.Fatalf("configuration error: %v", err)
	}

	logger.Printf("starting backup agent version=%s agent_id=%s target=%s", version.String(), cfg.AgentID, cfg.ServerURL)

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	app := runtime.New(cfg, logger)
	if err := app.Run(ctx); err != nil {
		logger.Fatalf("agent stopped with error: %v", err)
	}

	logger.Println("agent stopped cleanly")
}
