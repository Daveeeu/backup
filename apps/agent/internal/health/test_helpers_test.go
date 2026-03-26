package health

import (
	"io"
	"log/slog"
)

func nilLogger() *slog.Logger {
	return slog.New(slog.NewJSONHandler(io.Discard, nil))
}
