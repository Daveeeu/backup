package runtime

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"os"
	goruntime "runtime"
	"time"

	"backup-agent/internal/config"
	"backup-agent/internal/controlplane"
	"backup-agent/internal/identity"
	"backup-agent/pkg/version"
)

type App struct {
	config       config.Config
	logger       *slog.Logger
	controlPlane *controlplane.Client
	stateStore   *identity.Store
}

func New(cfg config.Config, logger *slog.Logger) *App {
	return &App{
		config:       cfg,
		logger:       logger,
		controlPlane: controlplane.New(cfg, logger),
		stateStore:   identity.NewStore(cfg.StateDir),
	}
}

func (app *App) Run(ctx context.Context) error {
	if err := app.prepareFilesystem(); err != nil {
		return err
	}

	descriptor, err := app.descriptor()
	if err != nil {
		return err
	}

	state, err := app.ensureRegistration(ctx, descriptor)
	if err != nil {
		return err
	}

	app.logger.Info(
		"agent ready",
		slog.String("agent_id", state.AgentID),
		slog.String("workspace_slug", state.Workspace.Slug),
		slog.String("state_path", app.stateStore.Path()),
	)

	return app.controlPlane.RunHeartbeatLoop(ctx, state, descriptor, app.config.HeartbeatInterval)
}

func (app *App) prepareFilesystem() error {
	if err := os.MkdirAll(app.config.BufferDir, 0o750); err != nil {
		return err
	}

	if err := identity.EnsureStateDir(app.config.StateDir); err != nil {
		return err
	}

	app.logger.Info(
		"local directories ready",
		slog.String("buffer_dir", app.config.BufferDir),
		slog.String("state_dir", app.config.StateDir),
	)

	return nil
}

func (app *App) ensureRegistration(
	ctx context.Context,
	descriptor controlplane.Descriptor,
) (identity.State, error) {
	state, err := app.stateStore.Load()
	if err == nil {
		app.logger.Info(
			"loaded persisted agent state",
			slog.String("agent_id", state.AgentID),
		)

		return state, nil
	}

	if !errors.Is(err, os.ErrNotExist) {
		return identity.State{}, err
	}

	if app.config.RegistrationToken == "" {
		return identity.State{}, fmt.Errorf("agent is not registered and AGENT_REGISTRATION_TOKEN is empty")
	}

	agentIdentity, err := identity.Generate()
	if err != nil {
		return identity.State{}, err
	}

	app.logger.Info(
		"generated agent identity",
		slog.String("fingerprint", agentIdentity.Fingerprint),
		slog.String("algorithm", agentIdentity.KeyAlgorithm),
	)

	registration, err := app.controlPlane.Register(
		ctx,
		app.config.RegistrationToken,
		agentIdentity,
		descriptor,
	)
	if err != nil {
		return identity.State{}, err
	}

	state = identity.State{
		AgentID: registration.AgentID,
		Credential: identity.Credential{
			ID:     registration.CredentialID,
			Secret: registration.Credential,
		},
		Identity:     agentIdentity,
		Workspace:    registration.Workspace,
		RegisteredAt: time.Now().UTC().Format(time.RFC3339),
	}

	if err := app.stateStore.Save(state); err != nil {
		return identity.State{}, err
	}

	app.logger.Info(
		"persisted agent state after registration",
		slog.String("agent_id", state.AgentID),
		slog.String("credential_id", state.Credential.ID),
	)

	return state, nil
}

func (app *App) descriptor() (controlplane.Descriptor, error) {
	hostname, err := os.Hostname()
	if err != nil {
		return controlplane.Descriptor{}, err
	}

	name := app.config.AgentName
	if name == "" {
		name = hostname
	}

	return controlplane.Descriptor{
		Name:     name,
		Hostname: hostname,
		Platform: goruntime.GOOS + "/" + goruntime.GOARCH,
		Version:  version.String(),
		Labels:   app.config.Labels,
	}, nil
}
