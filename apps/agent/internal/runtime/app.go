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
	"backup-agent/internal/health"
	"backup-agent/internal/identity"
	"backup-agent/internal/jobs"
	"backup-agent/pkg/version"
)

type App struct {
	config       config.Config
	logger       *slog.Logger
	controlPlane *controlplane.Client
	stateStore   *identity.Store
	jobRunner    *jobs.Runner
	healthState  *health.State
	healthServer *health.Server
}

func New(cfg config.Config, logger *slog.Logger) *App {
	healthState := health.NewState(version.String())

	app := &App{
		config:       cfg,
		logger:       logger,
		controlPlane: controlplane.New(cfg, logger),
		stateStore:   identity.NewStore(cfg.StateDir),
		jobRunner:    jobs.NewRunner(cfg, logger),
		healthState:  healthState,
	}

	if cfg.HealthAddress != "" {
		app.healthServer = health.NewServer(cfg.HealthAddress, healthState, logger)
	}

	return app
}

func (app *App) Run(ctx context.Context) error {
	if app.healthServer != nil {
		app.healthServer.Start()
		defer func() {
			shutdownCtx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
			defer cancel()

			if err := app.healthServer.Shutdown(shutdownCtx); err != nil && !errors.Is(err, context.Canceled) {
				app.logger.Warn("agent health server shutdown failed", slog.Any("error", err))
			}
		}()
	}

	if err := app.prepareFilesystem(); err != nil {
		app.healthState.MarkError(err)

		return err
	}

	descriptor, err := app.descriptor()
	if err != nil {
		app.healthState.MarkError(err)

		return err
	}

	state, err := app.ensureRegistration(ctx, descriptor)
	if err != nil {
		app.healthState.MarkError(err)

		return err
	}

	app.healthState.MarkRegistered(state.AgentID, state.Workspace.Slug)

	app.logger.Info(
		"agent ready",
		slog.String("agent_id", state.AgentID),
		slog.String("workspace_slug", state.Workspace.Slug),
		slog.String("state_path", app.stateStore.Path()),
	)

	return app.runControlLoop(ctx, state, descriptor)
}

func (app *App) prepareFilesystem() error {
	if err := os.MkdirAll(app.config.BufferDir, 0o700); err != nil {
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

func (app *App) runControlLoop(
	ctx context.Context,
	state identity.State,
	descriptor controlplane.Descriptor,
) error {
	if updatedState, checkInResult, err := app.checkInWithRecovery(ctx, state, descriptor, "initial heartbeat"); err != nil {
		app.healthState.MarkError(err)

		if !app.handleRetryable("initial heartbeat", err) {
			return err
		}
	} else {
		state = updatedState
		state = app.maybeRotateCredential(ctx, state, checkInResult.Rotation)
		app.healthState.MarkHeartbeat()
	}

	if updatedState, err := app.pollAndProcessJobsWithRecovery(ctx, state, "initial job poll"); err != nil {
		app.healthState.MarkError(err)

		if !app.handleRetryable("initial job poll", err) {
			return err
		}
	} else {
		state = updatedState
	}

	app.logger.Info(
		"control loop started",
		slog.String("agent_id", state.AgentID),
		slog.Duration("heartbeat_interval", app.config.HeartbeatInterval),
		slog.Duration("job_poll_interval", app.config.JobPollInterval),
		slog.Int("job_poll_limit", app.config.JobPollLimit),
	)

	heartbeatTicker := time.NewTicker(app.config.HeartbeatInterval)
	defer heartbeatTicker.Stop()

	jobPollTicker := time.NewTicker(app.config.JobPollInterval)
	defer jobPollTicker.Stop()

	for {
		select {
		case <-ctx.Done():
			return nil
		case <-heartbeatTicker.C:
			updatedState, checkInResult, err := app.checkInWithRecovery(ctx, state, descriptor, "heartbeat")
			if err != nil {
				app.healthState.MarkError(err)

				if !app.handleRetryable("heartbeat", err) {
					return err
				}
			} else {
				state = updatedState
				state = app.maybeRotateCredential(ctx, state, checkInResult.Rotation)
				app.healthState.MarkHeartbeat()
			}
		case <-jobPollTicker.C:
			updatedState, err := app.pollAndProcessJobsWithRecovery(ctx, state, "job poll")
			if err != nil {
				app.healthState.MarkError(err)

				if !app.handleRetryable("job poll", err) {
					return err
				}
			} else {
				state = updatedState
			}
		}
	}
}

func (app *App) maybeRotateCredential(
	ctx context.Context,
	state identity.State,
	rotation controlplane.CredentialRotation,
) identity.State {
	if !rotation.Recommended {
		return state
	}

	result, err := app.controlPlane.RotateCredential(ctx, state)
	if err != nil {
		app.logger.Warn(
			"agent credential rotation failed",
			slog.String("agent_id", state.AgentID),
			slog.String("credential_id", state.Credential.ID),
			slog.String("reason", rotation.Reason),
			slog.Any("error", err),
		)

		return state
	}

	updatedState, err := app.applyCredentialRotation(state, result)
	if err != nil {
		app.logger.Warn(
			"agent credential rotation could not be persisted",
			slog.String("agent_id", state.AgentID),
			slog.String("credential_id", state.Credential.ID),
			slog.Any("error", err),
		)

		return state
	}

	app.logger.Info(
		"agent credential rotation activated",
		slog.String("agent_id", updatedState.AgentID),
		slog.String("credential_id", updatedState.Credential.ID),
		slog.String("previous_credential_id", result.PreviousCredentialID),
		slog.String("rotation_reason", rotation.Reason),
	)

	return updatedState
}

func (app *App) applyCredentialRotation(
	state identity.State,
	rotation controlplane.RotateCredentialResult,
) (identity.State, error) {
	updatedState := state
	updatedState.Credential = identity.Credential{
		ID:     rotation.CredentialID,
		Secret: rotation.Credential,
	}

	if err := app.stateStore.Save(updatedState); err != nil {
		return state, err
	}

	return updatedState, nil
}

func (app *App) pollAndProcessJobs(ctx context.Context, state identity.State) error {
	queuedJobs, err := app.controlPlane.PollJobs(ctx, state, app.config.JobPollLimit)
	if err != nil {
		return err
	}

	if len(queuedJobs) == 0 {
		app.logger.Debug(
			"no queued jobs available",
			slog.String("agent_id", state.AgentID),
		)
		app.healthState.MarkJobPoll()

		return nil
	}

	app.logger.Info(
		"received jobs from control plane",
		slog.String("agent_id", state.AgentID),
		slog.Int("job_count", len(queuedJobs)),
	)

	for _, job := range queuedJobs {
		if err := app.processJob(ctx, state, job); err != nil {
			app.healthState.MarkError(err)

			if app.handleRetryable("job execution", err) {
				continue
			}

			return err
		}
	}

	app.healthState.MarkJobPoll()

	return nil
}

func (app *App) processJob(ctx context.Context, state identity.State, job jobs.Job) error {
	app.logger.Info(
		"starting job execution",
		slog.String("job_id", job.ID),
		slog.String("job_type", string(job.Type)),
		slog.String("status", job.Status),
	)

	if err := app.controlPlane.StartJob(ctx, state, job.ID); err != nil {
		if app.shouldSkipRejectedJob(err, job) {
			return nil
		}

		return err
	}

	if job.NeedsSecretResolution() {
		resolvedSecrets, err := app.controlPlane.ResolveJobSecrets(ctx, state, job.ID)
		if err != nil {
			app.healthState.MarkError(err)

			if controlplane.IsRetryable(err) {
				return err
			}

			failResult := map[string]any{
				"workflow":                 string(job.Type),
				"job_type":                 string(job.Type),
				"secret_resolution_failed": true,
			}

			if requestError, ok := err.(*controlplane.RequestError); ok && requestError.Code != "" {
				failResult["error_code"] = requestError.Code
			}

			if failErr := app.controlPlane.FailJob(
				ctx,
				state,
				job.ID,
				err.Error(),
				"Job secrets could not be resolved on the agent.",
				false,
				failResult,
			); failErr != nil {
				if controlplane.IsRetryable(failErr) {
					return failErr
				}

				if app.shouldSkipRejectedJob(failErr, job) {
					app.logger.Warn(
						"job secret resolution failure could not be reported because the job was already rejected",
						slog.String("job_id", job.ID),
						slog.Any("error", failErr),
					)

					return nil
				}

				return fmt.Errorf("job secret resolution failed for job %s (%v) and could not be reported: %w", job.ID, err, failErr)
			}

			app.logger.Warn(
				"job failed during secret resolution",
				slog.String("job_id", job.ID),
				slog.String("job_type", string(job.Type)),
				slog.Any("error", err),
			)

			return nil
		}

		job.ApplyResolvedSecrets(resolvedSecrets)
		defer job.ClearResolvedSecrets()
	}

	result, err := app.jobRunner.Execute(ctx, job, jobs.ProgressReporterFunc(func(
		ctx context.Context,
		job jobs.Job,
		progress int,
		statusMessage string,
		result map[string]any,
	) error {
		return app.controlPlane.ReportJobProgress(ctx, state, job.ID, progress, statusMessage, result)
	}))
	if err != nil {
		app.healthState.MarkError(err)

		if controlplane.IsRetryable(err) {
			return err
		}

		retryable := jobs.IsRetryable(err)
		failResult := map[string]any{
			"workflow": string(job.Type),
			"job_type": string(job.Type),
		}

		if workflowError := jobs.AsWorkflowError(err); workflowError != nil {
			failResult["error_code"] = workflowError.Code
			failResult["retryable"] = workflowError.Retryable
		}

		if failErr := app.controlPlane.FailJob(
			ctx,
			state,
			job.ID,
			err.Error(),
			"Job execution failed on the agent.",
			retryable,
			failResult,
		); failErr != nil {
			if controlplane.IsRetryable(failErr) {
				return failErr
			}

			if app.shouldSkipRejectedJob(failErr, job) {
				app.logger.Warn(
					"job failure report was rejected after local execution failure",
					slog.String("job_id", job.ID),
					slog.String("job_type", string(job.Type)),
					slog.Any("error", failErr),
				)

				return nil
			}

			return fmt.Errorf("job %s failed locally (%v) and could not be reported: %w", job.ID, err, failErr)
		}

		app.logger.Warn(
			"job failed",
			slog.String("job_id", job.ID),
			slog.String("job_type", string(job.Type)),
			slog.Any("error", err),
			slog.Bool("retryable", retryable),
		)

		return nil
	}

	artifactIDs := make([]string, 0, len(result.Artifacts))

	for _, artifact := range result.Artifacts {
		registeredArtifact, registerErr := app.controlPlane.RegisterArtifact(ctx, state, job.ID, artifact)
		if registerErr != nil {
			if controlplane.IsRetryable(registerErr) {
				return registerErr
			}

			failResult := cloneResult(result.Result)
			failResult["artifact_registration_failed"] = true

			if failErr := app.controlPlane.FailJob(
				ctx,
				state,
				job.ID,
				registerErr.Error(),
				"Artifact metadata could not be persisted in the control plane.",
				false,
				failResult,
			); failErr != nil {
				if controlplane.IsRetryable(failErr) {
					return failErr
				}

				if app.shouldSkipRejectedJob(failErr, job) {
					app.logger.Warn(
						"artifact registration failure could not be reported because the job was already rejected",
						slog.String("job_id", job.ID),
						slog.Any("error", failErr),
					)

					return nil
				}

				return fmt.Errorf("artifact registration failed for job %s (%v) and could not be reported: %w", job.ID, registerErr, failErr)
			}

			app.logger.Warn(
				"job failed during artifact registration",
				slog.String("job_id", job.ID),
				slog.Any("error", registerErr),
			)

			return nil
		}

		artifactIDs = append(artifactIDs, registeredArtifact.ID)
	}

	if result.Result == nil {
		result.Result = map[string]any{}
	}

	if len(artifactIDs) > 0 {
		result.Result["artifact_ids"] = artifactIDs
		result.Result["artifact_count"] = len(artifactIDs)
	}

	if err := app.controlPlane.CompleteJob(ctx, state, job.ID, result.StatusMessage, result.Result); err != nil {
		app.healthState.MarkError(err)

		if app.shouldSkipRejectedJob(err, job) {
			return nil
		}

		return err
	}

	app.logger.Info(
		"job completed",
		slog.String("job_id", job.ID),
		slog.String("job_type", string(job.Type)),
	)

	return nil
}

func (app *App) shouldSkipRejectedJob(err error, job jobs.Job) bool {
	if controlplane.IsRetryable(err) {
		return false
	}

	requestError, ok := err.(*controlplane.RequestError)
	if !ok {
		return false
	}

	switch requestError.Code {
	case "workspace_limit_exceeded", "workspace_feature_unavailable", "workspace_feature_consent_required":
		app.logger.Warn(
			"control plane rejected backup job before completion",
			slog.String("job_id", job.ID),
			slog.String("job_type", string(job.Type)),
			slog.Int("status", requestError.Status),
			slog.String("code", requestError.Code),
			slog.String("message", requestError.Message),
		)

		return true
	}

	if requestError.Status == 409 || requestError.Status == 422 {
		app.logger.Warn(
			"control plane rejected job transition",
			slog.String("job_id", job.ID),
			slog.String("job_type", string(job.Type)),
			slog.Int("status", requestError.Status),
			slog.String("code", requestError.Code),
			slog.String("message", requestError.Message),
		)

		return true
	}

	return false
}

func (app *App) handleRetryable(operation string, err error) bool {
	if controlplane.IsRetryable(err) || errors.Is(err, context.DeadlineExceeded) {
		app.logger.Warn(
			"transient control plane error",
			slog.String("operation", operation),
			slog.Any("error", err),
		)

		return true
	}

	return false
}

func cloneResult(input map[string]any) map[string]any {
	if input == nil {
		return map[string]any{}
	}

	output := make(map[string]any, len(input))

	for key, value := range input {
		output[key] = value
	}

	return output
}

func (app *App) checkInWithRecovery(
	ctx context.Context,
	state identity.State,
	descriptor controlplane.Descriptor,
	operation string,
) (identity.State, controlplane.CheckInResult, error) {
	result, err := app.controlPlane.CheckIn(ctx, state, descriptor)
	if err == nil {
		return state, result, nil
	}

	recoveredState, recovered, recoveryErr := app.recoverCredentialStateFromDisk(operation, state, err)
	if recoveryErr != nil {
		return state, controlplane.CheckInResult{}, recoveryErr
	}

	if !recovered {
		return state, controlplane.CheckInResult{}, err
	}

	result, err = app.controlPlane.CheckIn(ctx, recoveredState, descriptor)
	if err != nil {
		return recoveredState, controlplane.CheckInResult{}, err
	}

	return recoveredState, result, nil
}

func (app *App) pollAndProcessJobsWithRecovery(
	ctx context.Context,
	state identity.State,
	operation string,
) (identity.State, error) {
	if err := app.pollAndProcessJobs(ctx, state); err != nil {
		recoveredState, recovered, recoveryErr := app.recoverCredentialStateFromDisk(operation, state, err)
		if recoveryErr != nil {
			return state, recoveryErr
		}

		if !recovered {
			return state, err
		}

		if err := app.pollAndProcessJobs(ctx, recoveredState); err != nil {
			return recoveredState, err
		}

		return recoveredState, nil
	}

	return state, nil
}

func (app *App) recoverCredentialStateFromDisk(
	operation string,
	state identity.State,
	err error,
) (identity.State, bool, error) {
	if !controlplane.IsCredentialFailure(err) {
		return state, false, nil
	}

	loadedState, loadErr := app.stateStore.Load()
	if loadErr != nil {
		app.logger.Error(
			"agent credential was rejected and replacement state could not be loaded",
			slog.String("operation", operation),
			slog.String("agent_id", state.AgentID),
			slog.String("credential_id", state.Credential.ID),
			slog.String("error_code", controlplane.ErrorCode(err)),
			slog.Any("error", loadErr),
		)

		return state, false, loadErr
	}

	if loadedState.AgentID != state.AgentID ||
		loadedState.Credential.ID == "" ||
		loadedState.Credential.Secret == "" ||
		(loadedState.Credential.ID == state.Credential.ID &&
			loadedState.Credential.Secret == state.Credential.Secret) {
		app.logger.Error(
			"agent credential was rejected and no replacement credential was available on disk",
			slog.String("operation", operation),
			slog.String("agent_id", state.AgentID),
			slog.String("credential_id", state.Credential.ID),
			slog.String("error_code", controlplane.ErrorCode(err)),
			slog.String("message", err.Error()),
		)

		return state, false, nil
	}

	app.logger.Warn(
		"reloaded updated agent credential from local state after control plane rejection",
		slog.String("operation", operation),
		slog.String("agent_id", state.AgentID),
		slog.String("previous_credential_id", state.Credential.ID),
		slog.String("credential_id", loadedState.Credential.ID),
		slog.String("error_code", controlplane.ErrorCode(err)),
	)

	return loadedState, true, nil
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
		app.healthState.MarkRegistered(state.AgentID, state.Workspace.Slug)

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
		app.healthState.MarkError(err)

		return identity.State{}, err
	}

	app.logger.Info(
		"persisted agent state after registration",
		slog.String("agent_id", state.AgentID),
		slog.String("credential_id", state.Credential.ID),
	)

	app.healthState.MarkRegistered(state.AgentID, state.Workspace.Slug)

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
