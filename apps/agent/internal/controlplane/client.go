package controlplane

import (
	"bytes"
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"strings"
	"time"

	"backup-agent/internal/config"
	"backup-agent/internal/identity"
	"backup-agent/internal/jobs"
)

const requestRetryAttempts = 3

type Client struct {
	baseURL    string
	httpClient *http.Client
	logger     *slog.Logger
}

type Descriptor struct {
	Name     string
	Hostname string
	Platform string
	Version  string
	Labels   map[string]string
}

type RegistrationResult struct {
	AgentID      string
	CredentialID string
	Credential   string
	Workspace    identity.WorkspaceRef
}

type CredentialRotation struct {
	Recommended bool
	Reason      string
}

type CheckInResult struct {
	CheckedInAt string
	Rotation    CredentialRotation
}

type RotateCredentialResult struct {
	CredentialID         string
	Credential           string
	PreviousCredentialID string
}

type apiResponse[T any] struct {
	Success bool   `json:"success"`
	Message string `json:"message"`
	Data    T      `json:"data"`
}

type apiErrorResponse struct {
	Message string              `json:"message"`
	Errors  map[string][]string `json:"errors"`
	Meta    map[string]any      `json:"meta"`
}

type registerRequest struct {
	RegistrationToken string            `json:"registration_token"`
	Name              string            `json:"name"`
	Hostname          string            `json:"hostname,omitempty"`
	Platform          string            `json:"platform,omitempty"`
	Version           string            `json:"version,omitempty"`
	Fingerprint       string            `json:"fingerprint"`
	KeyAlgorithm      string            `json:"key_algorithm"`
	PublicKey         string            `json:"public_key"`
	Labels            map[string]string `json:"labels,omitempty"`
}

type registerResponseData struct {
	Agent struct {
		ID        string `json:"id"`
		Workspace struct {
			ID   int64  `json:"id"`
			Name string `json:"name"`
			Slug string `json:"slug"`
		} `json:"workspace"`
	} `json:"agent"`
	Credential struct {
		ID     string `json:"id"`
		Secret string `json:"secret"`
	} `json:"credential"`
}

type checkInRequest struct {
	Hostname string            `json:"hostname,omitempty"`
	Platform string            `json:"platform,omitempty"`
	Version  string            `json:"version,omitempty"`
	Labels   map[string]string `json:"labels,omitempty"`
}

type checkInResponseData struct {
	Agent struct {
		ID     string `json:"id"`
		Status string `json:"status"`
	} `json:"agent"`
	CheckedInAt string `json:"checked_in_at"`
	Credential  struct {
		ID                  string `json:"id"`
		RotationRecommended bool   `json:"rotation_recommended"`
		RotationReason      string `json:"rotation_reason"`
	} `json:"credential"`
}

type rotateCredentialResponseData struct {
	Credential struct {
		ID                   string `json:"id"`
		Secret               string `json:"secret"`
		PreviousCredentialID string `json:"previous_credential_id"`
	} `json:"credential"`
}

type pollJobsRequest struct {
	Limit int `json:"limit"`
}

type pollJobsResponseData struct {
	Jobs []jobs.Job `json:"jobs"`
}

type resolveJobSecretsResponseData struct {
	SecretReference struct {
		ID            string `json:"id"`
		SchemaVersion int    `json:"schema_version"`
		ExpiresAt     string `json:"expires_at"`
	} `json:"secret_reference"`
	Secrets jobs.ResolvedSecrets `json:"secrets"`
}

type jobProgressRequest struct {
	ProgressPercentage int            `json:"progress_percentage"`
	StatusMessage      string         `json:"status_message,omitempty"`
	Result             map[string]any `json:"result,omitempty"`
}

type completeJobRequest struct {
	StatusMessage string         `json:"status_message,omitempty"`
	Result        map[string]any `json:"result,omitempty"`
}

type registerArtifactRequest struct {
	Name                 string         `json:"name"`
	StorageProvider      string         `json:"storage_provider"`
	StorageBucket        string         `json:"storage_bucket"`
	StorageRegion        string         `json:"storage_region,omitempty"`
	StorageEndpoint      string         `json:"storage_endpoint,omitempty"`
	StoragePath          string         `json:"storage_path"`
	SizeBytes            int64          `json:"size_bytes"`
	ChecksumSHA256       string         `json:"checksum_sha256"`
	CompressionAlgorithm string         `json:"compression_algorithm,omitempty"`
	EncryptionAlgorithm  string         `json:"encryption_algorithm,omitempty"`
	EncryptionVersion    string         `json:"encryption_version,omitempty"`
	Metadata             map[string]any `json:"metadata,omitempty"`
	UploadedAt           string         `json:"uploaded_at"`
}

type registerArtifactResponseData struct {
	Artifact struct {
		ID          string `json:"id"`
		StoragePath string `json:"storage_path"`
	} `json:"artifact"`
}

type failJobRequest struct {
	ErrorMessage  string         `json:"error_message"`
	StatusMessage string         `json:"status_message,omitempty"`
	Retryable     bool           `json:"retryable"`
	Result        map[string]any `json:"result,omitempty"`
}

type RegisteredArtifact struct {
	ID          string
	StoragePath string
}

func New(cfg config.Config, logger *slog.Logger) *Client {
	return &Client{
		baseURL: strings.TrimRight(cfg.ServerURL, "/"),
		httpClient: &http.Client{
			Timeout: cfg.HTTPTimeout,
		},
		logger: logger,
	}
}

func (client *Client) Register(
	ctx context.Context,
	registrationToken string,
	agentIdentity identity.Identity,
	descriptor Descriptor,
) (RegistrationResult, error) {
	payload := registerRequest{
		RegistrationToken: registrationToken,
		Name:              descriptor.Name,
		Hostname:          descriptor.Hostname,
		Platform:          descriptor.Platform,
		Version:           descriptor.Version,
		Fingerprint:       agentIdentity.Fingerprint,
		KeyAlgorithm:      agentIdentity.KeyAlgorithm,
		PublicKey:         agentIdentity.PublicKey,
		Labels:            descriptor.Labels,
	}

	var response registerResponseData
	if err := client.postJSON(ctx, "/api/v1/agents/register", payload, nil, &response); err != nil {
		return RegistrationResult{}, err
	}

	client.logger.Info(
		"agent registration accepted",
		slog.String("agent_id", response.Agent.ID),
		slog.Int64("workspace_id", response.Agent.Workspace.ID),
		slog.String("workspace_slug", response.Agent.Workspace.Slug),
	)

	return RegistrationResult{
		AgentID:      response.Agent.ID,
		CredentialID: response.Credential.ID,
		Credential:   response.Credential.Secret,
		Workspace: identity.WorkspaceRef{
			ID:   response.Agent.Workspace.ID,
			Name: response.Agent.Workspace.Name,
			Slug: response.Agent.Workspace.Slug,
		},
	}, nil
}

func (client *Client) CheckIn(
	ctx context.Context,
	state identity.State,
	descriptor Descriptor,
) (CheckInResult, error) {
	var response checkInResponseData
	if err := client.postJSON(ctx, "/api/v1/agents/check-in", checkInRequest{
		Hostname: descriptor.Hostname,
		Platform: descriptor.Platform,
		Version:  descriptor.Version,
		Labels:   descriptor.Labels,
	}, client.agentHeaders(state), &response); err != nil {
		return CheckInResult{}, err
	}

	client.logger.Debug(
		"agent check-in succeeded",
		slog.String("agent_id", response.Agent.ID),
		slog.String("status", response.Agent.Status),
		slog.String("checked_in_at", response.CheckedInAt),
	)

	return CheckInResult{
		CheckedInAt: response.CheckedInAt,
		Rotation: CredentialRotation{
			Recommended: response.Credential.RotationRecommended,
			Reason:      response.Credential.RotationReason,
		},
	}, nil
}

func (client *Client) RotateCredential(ctx context.Context, state identity.State) (RotateCredentialResult, error) {
	var response rotateCredentialResponseData
	if err := client.postJSON(ctx, "/api/v1/agents/credentials/rotate", map[string]any{}, client.agentHeaders(state), &response); err != nil {
		return RotateCredentialResult{}, err
	}

	client.logger.Info(
		"agent credential rotated",
		slog.String("agent_id", state.AgentID),
		slog.String("credential_id", response.Credential.ID),
		slog.String("previous_credential_id", response.Credential.PreviousCredentialID),
	)

	return RotateCredentialResult{
		CredentialID:         response.Credential.ID,
		Credential:           response.Credential.Secret,
		PreviousCredentialID: response.Credential.PreviousCredentialID,
	}, nil
}

func (client *Client) PollJobs(ctx context.Context, state identity.State, limit int) ([]jobs.Job, error) {
	var response pollJobsResponseData
	if err := client.postJSON(ctx, "/api/v1/agents/jobs/poll", pollJobsRequest{
		Limit: limit,
	}, client.agentHeaders(state), &response); err != nil {
		return nil, err
	}

	return response.Jobs, nil
}

func (client *Client) StartJob(ctx context.Context, state identity.State, jobID string) error {
	return client.postJSON(ctx, "/api/v1/agents/jobs/"+jobID+"/start", map[string]any{}, client.agentHeaders(state), nil)
}

func (client *Client) ResolveJobSecrets(
	ctx context.Context,
	state identity.State,
	jobID string,
) (jobs.ResolvedSecrets, error) {
	var response resolveJobSecretsResponseData
	if err := client.postJSON(
		ctx,
		"/api/v1/agents/jobs/"+jobID+"/secrets",
		map[string]any{},
		client.agentHeaders(state),
		&response,
	); err != nil {
		return jobs.ResolvedSecrets{}, err
	}

	return response.Secrets, nil
}

func (client *Client) ReportJobProgress(
	ctx context.Context,
	state identity.State,
	jobID string,
	progress int,
	statusMessage string,
	result map[string]any,
) error {
	return client.postJSON(ctx, "/api/v1/agents/jobs/"+jobID+"/progress", jobProgressRequest{
		ProgressPercentage: progress,
		StatusMessage:      statusMessage,
		Result:             result,
	}, client.agentHeaders(state), nil)
}

func (client *Client) CompleteJob(
	ctx context.Context,
	state identity.State,
	jobID string,
	statusMessage string,
	result map[string]any,
) error {
	return client.postJSON(ctx, "/api/v1/agents/jobs/"+jobID+"/complete", completeJobRequest{
		StatusMessage: statusMessage,
		Result:        result,
	}, client.agentHeaders(state), nil)
}

func (client *Client) RegisterArtifact(
	ctx context.Context,
	state identity.State,
	jobID string,
	artifact jobs.Artifact,
) (RegisteredArtifact, error) {
	var response registerArtifactResponseData

	if err := client.postJSON(ctx, "/api/v1/agents/jobs/"+jobID+"/artifacts", registerArtifactRequest{
		Name:                 artifact.Name,
		StorageProvider:      artifact.StorageProvider,
		StorageBucket:        artifact.StorageBucket,
		StorageRegion:        artifact.StorageRegion,
		StorageEndpoint:      artifact.StorageEndpoint,
		StoragePath:          artifact.StoragePath,
		SizeBytes:            artifact.SizeBytes,
		ChecksumSHA256:       artifact.ChecksumSHA256,
		CompressionAlgorithm: artifact.CompressionAlgorithm,
		EncryptionAlgorithm:  artifact.EncryptionAlgorithm,
		EncryptionVersion:    artifact.EncryptionVersion,
		Metadata:             artifact.Metadata,
		UploadedAt:           artifact.UploadedAt,
	}, client.agentHeaders(state), &response); err != nil {
		return RegisteredArtifact{}, err
	}

	return RegisteredArtifact{
		ID:          response.Artifact.ID,
		StoragePath: response.Artifact.StoragePath,
	}, nil
}

func (client *Client) FailJob(
	ctx context.Context,
	state identity.State,
	jobID string,
	errorMessage string,
	statusMessage string,
	retryable bool,
	result map[string]any,
) error {
	return client.postJSON(ctx, "/api/v1/agents/jobs/"+jobID+"/fail", failJobRequest{
		ErrorMessage:  errorMessage,
		StatusMessage: statusMessage,
		Retryable:     retryable,
		Result:        result,
	}, client.agentHeaders(state), nil)
}

func (client *Client) agentHeaders(state identity.State) map[string]string {
	return map[string]string{
		"Authorization":         "Bearer " + state.Credential.Secret,
		"X-Agent-Id":            state.AgentID,
		"X-Agent-Credential-Id": state.Credential.ID,
	}
}

func (client *Client) postJSON(
	ctx context.Context,
	path string,
	payload any,
	headers map[string]string,
	target any,
) error {
	body, err := json.Marshal(payload)
	if err != nil {
		return err
	}

	var lastErr error

	for attempt := 1; attempt <= requestRetryAttempts; attempt++ {
		if attempt > 1 {
			delay := time.Duration(attempt-1) * 500 * time.Millisecond

			client.logger.Warn(
				"retrying control plane request",
				slog.String("path", path),
				slog.Int("attempt", attempt),
				slog.Duration("delay", delay),
				slog.Any("error", lastErr),
			)

			select {
			case <-ctx.Done():
				return ctx.Err()
			case <-time.After(delay):
			}
		}

		lastErr = client.postJSONOnce(ctx, path, body, headers, target)
		if lastErr == nil {
			return nil
		}

		if !IsRetryable(lastErr) {
			return lastErr
		}
	}

	return lastErr
}

func (client *Client) postJSONOnce(
	ctx context.Context,
	path string,
	body []byte,
	headers map[string]string,
	target any,
) error {
	request, err := http.NewRequestWithContext(
		ctx,
		http.MethodPost,
		client.baseURL+path,
		bytes.NewReader(body),
	)
	if err != nil {
		return err
	}

	request.Header.Set("Accept", "application/json")
	request.Header.Set("Content-Type", "application/json")

	for key, value := range headers {
		request.Header.Set(key, value)
	}

	response, err := client.httpClient.Do(request)
	if err != nil {
		return &RequestError{
			Path:      path,
			Retryable: true,
			Err:       err,
		}
	}
	defer response.Body.Close()

	responseBody, err := io.ReadAll(response.Body)
	if err != nil {
		return &RequestError{
			Path:      path,
			Retryable: true,
			Err:       err,
		}
	}

	if response.StatusCode < http.StatusOK || response.StatusCode >= http.StatusMultipleChoices {
		var apiError apiErrorResponse
		if err := json.Unmarshal(responseBody, &apiError); err == nil && apiError.Message != "" {
			return &RequestError{
				Path:      path,
				Status:    response.StatusCode,
				Message:   apiError.Message,
				Code:      apiErrorCode(apiError.Meta),
				Errors:    apiError.Errors,
				Meta:      apiError.Meta,
				Retryable: response.StatusCode == http.StatusTooManyRequests || response.StatusCode >= http.StatusInternalServerError,
			}
		}

		return &RequestError{
			Path:      path,
			Status:    response.StatusCode,
			Retryable: response.StatusCode == http.StatusTooManyRequests || response.StatusCode >= http.StatusInternalServerError,
		}
	}

	var wrapper apiResponse[json.RawMessage]
	if err := json.Unmarshal(responseBody, &wrapper); err != nil {
		return &RequestError{
			Path:      path,
			Retryable: false,
			Err:       err,
		}
	}

	if target == nil {
		return nil
	}

	if len(wrapper.Data) == 0 {
		return nil
	}

	if err := json.Unmarshal(wrapper.Data, target); err != nil {
		return &RequestError{
			Path:      path,
			Retryable: false,
			Err:       err,
		}
	}

	return nil
}

func apiErrorCode(meta map[string]any) string {
	code, _ := meta["code"].(string)

	return code
}
