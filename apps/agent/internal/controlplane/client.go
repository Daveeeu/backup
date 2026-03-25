package controlplane

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"strings"
	"time"

	"backup-agent/internal/config"
	"backup-agent/internal/identity"
)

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

type apiResponse[T any] struct {
	Success bool   `json:"success"`
	Message string `json:"message"`
	Data    T      `json:"data"`
}

type apiErrorResponse struct {
	Message string              `json:"message"`
	Errors  map[string][]string `json:"errors"`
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
) error {
	headers := map[string]string{
		"Authorization":         "Bearer " + state.Credential.Secret,
		"X-Agent-Id":            state.AgentID,
		"X-Agent-Credential-Id": state.Credential.ID,
	}

	var response checkInResponseData
	if err := client.postJSON(ctx, "/api/v1/agents/check-in", checkInRequest{
		Hostname: descriptor.Hostname,
		Platform: descriptor.Platform,
		Version:  descriptor.Version,
		Labels:   descriptor.Labels,
	}, headers, &response); err != nil {
		return err
	}

	client.logger.Debug(
		"agent check-in succeeded",
		slog.String("agent_id", response.Agent.ID),
		slog.String("status", response.Agent.Status),
		slog.String("checked_in_at", response.CheckedInAt),
	)

	return nil
}

func (client *Client) RunHeartbeatLoop(
	ctx context.Context,
	state identity.State,
	descriptor Descriptor,
	interval time.Duration,
) error {
	if err := client.CheckIn(ctx, state, descriptor); err != nil {
		return err
	}

	client.logger.Info(
		"heartbeat loop started",
		slog.String("agent_id", state.AgentID),
		slog.Duration("interval", interval),
	)

	ticker := time.NewTicker(interval)
	defer ticker.Stop()

	for {
		select {
		case <-ctx.Done():
			return nil
		case <-ticker.C:
			if err := client.CheckIn(ctx, state, descriptor); err != nil {
				return err
			}
		}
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
		return err
	}
	defer response.Body.Close()

	responseBody, err := io.ReadAll(response.Body)
	if err != nil {
		return err
	}

	if response.StatusCode < http.StatusOK || response.StatusCode >= http.StatusMultipleChoices {
		var apiError apiErrorResponse
		if err := json.Unmarshal(responseBody, &apiError); err == nil && apiError.Message != "" {
			return fmt.Errorf("control plane request failed: %s (status %d)", apiError.Message, response.StatusCode)
		}

		return fmt.Errorf("control plane request failed with status %d", response.StatusCode)
	}

	var wrapper apiResponse[json.RawMessage]
	if err := json.Unmarshal(responseBody, &wrapper); err != nil {
		return err
	}

	if target == nil {
		return nil
	}

	return json.Unmarshal(wrapper.Data, target)
}
