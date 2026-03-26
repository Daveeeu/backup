package health

import (
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"sync"
	"time"
)

type State struct {
	mu          sync.RWMutex
	startedAt   time.Time
	version     string
	registered  bool
	ready       bool
	agentID     string
	workspace   string
	lastCheckIn time.Time
	lastJobPoll time.Time
	lastError   string
}

func NewState(version string) *State {
	return &State{
		startedAt: time.Now().UTC(),
		version:   version,
	}
}

func (state *State) MarkRegistered(agentID string, workspaceSlug string) {
	state.mu.Lock()
	defer state.mu.Unlock()

	state.registered = true
	state.agentID = agentID
	state.workspace = workspaceSlug
}

func (state *State) MarkHeartbeat() {
	state.mu.Lock()
	defer state.mu.Unlock()

	state.ready = true
	state.lastCheckIn = time.Now().UTC()
	state.lastError = ""
}

func (state *State) MarkJobPoll() {
	state.mu.Lock()
	defer state.mu.Unlock()

	state.lastJobPoll = time.Now().UTC()
	state.lastError = ""
}

func (state *State) MarkError(err error) {
	if err == nil {
		return
	}

	state.mu.Lock()
	defer state.mu.Unlock()

	state.lastError = err.Error()
}

func (state *State) livePayload() map[string]any {
	state.mu.RLock()
	defer state.mu.RUnlock()

	return map[string]any{
		"status":     "ok",
		"service":    "agent",
		"version":    state.version,
		"started_at": state.startedAt.Format(time.RFC3339),
	}
}

func (state *State) readyPayload() (int, map[string]any) {
	state.mu.RLock()
	defer state.mu.RUnlock()

	statusCode := http.StatusOK
	status := "ok"
	if !state.registered || !state.ready {
		statusCode = http.StatusServiceUnavailable
		status = "starting"
	}

	return statusCode, map[string]any{
		"status":           status,
		"service":          "agent",
		"version":          state.version,
		"registered":       state.registered,
		"ready":            state.ready,
		"agent_id":         state.agentID,
		"workspace_slug":   state.workspace,
		"last_check_in_at": formatTime(state.lastCheckIn),
		"last_job_poll_at": formatTime(state.lastJobPoll),
		"last_error":       state.lastError,
	}
}

func formatTime(value time.Time) any {
	if value.IsZero() {
		return nil
	}

	return value.Format(time.RFC3339)
}

type Server struct {
	address string
	logger  *slog.Logger
	server  *http.Server
}

func NewServer(address string, state *State, logger *slog.Logger) *Server {
	if logger == nil {
		logger = slog.New(slog.NewJSONHandler(io.Discard, nil))
	}

	mux := http.NewServeMux()
	mux.HandleFunc("/healthz", func(writer http.ResponseWriter, request *http.Request) {
		writeJSON(writer, http.StatusOK, state.livePayload())
	})
	mux.HandleFunc("/readyz", func(writer http.ResponseWriter, request *http.Request) {
		statusCode, payload := state.readyPayload()
		writeJSON(writer, statusCode, payload)
	})

	return &Server{
		address: address,
		logger:  logger,
		server: &http.Server{
			Addr:              address,
			Handler:           mux,
			ReadHeaderTimeout: 5 * time.Second,
		},
	}
}

func (server *Server) Start() {
	go func() {
		server.logger.Info("agent health server listening", slog.String("address", server.address))

		if err := server.server.ListenAndServe(); err != nil && err != http.ErrServerClosed {
			server.logger.Error("agent health server stopped unexpectedly", slog.Any("error", err))
		}
	}()
}

func (server *Server) Shutdown(ctx context.Context) error {
	return server.server.Shutdown(ctx)
}

func writeJSON(writer http.ResponseWriter, status int, payload map[string]any) {
	writer.Header().Set("Content-Type", "application/json")
	writer.WriteHeader(status)
	_ = json.NewEncoder(writer).Encode(payload)
}
