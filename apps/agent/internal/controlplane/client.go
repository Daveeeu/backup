package controlplane

import (
	"context"
	"log"
	"time"

	"backup-agent/internal/config"
)

type Client struct {
	config config.Config
	logger *log.Logger
}

func New(cfg config.Config, logger *log.Logger) *Client {
	return &Client{
		config: cfg,
		logger: logger,
	}
}

func (client *Client) Run(ctx context.Context) error {
	client.logger.Printf(
		"establishing outbound control-plane channel tenant=%s server=%s",
		client.config.TenantSlug,
		client.config.ServerURL,
	)

	ticker := time.NewTicker(client.config.HeartbeatInterval)
	defer ticker.Stop()

	client.logger.Printf("control-plane placeholder connected labels=%v", client.config.Labels)

	for {
		select {
		case <-ctx.Done():
			return nil
		case tickTime := <-ticker.C:
			client.logger.Printf(
				"heartbeat sent agent_id=%s timestamp=%s",
				client.config.AgentID,
				tickTime.UTC().Format(time.RFC3339),
			)
		}
	}
}
