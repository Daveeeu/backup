package runtime

import (
	"context"
	"log"
	"os"

	"backup-agent/internal/config"
	"backup-agent/internal/controlplane"
)

type App struct {
	config       config.Config
	logger       *log.Logger
	controlPlane *controlplane.Client
}

func New(cfg config.Config, logger *log.Logger) *App {
	return &App{
		config:       cfg,
		logger:       logger,
		controlPlane: controlplane.New(cfg, logger),
	}
}

func (app *App) Run(ctx context.Context) error {
	if err := os.MkdirAll(app.config.BufferDir, 0o755); err != nil {
		return err
	}

	app.logger.Printf("buffer directory ready path=%s", app.config.BufferDir)

	return app.controlPlane.Run(ctx)
}
