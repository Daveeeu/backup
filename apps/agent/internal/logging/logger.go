package logging

import (
	"fmt"
	"log/slog"
	"os"
	"reflect"
	"strings"
)

func New(level string) (*slog.Logger, error) {
	logLevel, err := parseLevel(level)
	if err != nil {
		return nil, err
	}

	handler := slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{
		Level: logLevel,
		ReplaceAttr: func(groups []string, attr slog.Attr) slog.Attr {
			attr.Value = sanitizeValue(attr.Key, attr.Value)

			return attr
		},
	})

	return slog.New(handler), nil
}

func parseLevel(value string) (slog.Level, error) {
	switch strings.ToLower(strings.TrimSpace(value)) {
	case "", "info":
		return slog.LevelInfo, nil
	case "debug":
		return slog.LevelDebug, nil
	case "warn", "warning":
		return slog.LevelWarn, nil
	case "error":
		return slog.LevelError, nil
	default:
		return 0, fmt.Errorf("unsupported log level %q", value)
	}
}

func sanitizeValue(key string, value slog.Value) slog.Value {
	if isSensitiveKey(key) {
		return slog.StringValue("[REDACTED]")
	}

	if value.Kind() != slog.KindAny {
		return value
	}

	return slog.AnyValue(sanitizeAny(value.Any()))
}

func sanitizeAny(input any) any {
	switch value := input.(type) {
	case map[string]any:
		output := make(map[string]any, len(value))
		for key, item := range value {
			if isSensitiveKey(key) {
				output[key] = "[REDACTED]"
				continue
			}

			output[key] = sanitizeAny(item)
		}

		return output
	case []any:
		output := make([]any, 0, len(value))
		for _, item := range value {
			output = append(output, sanitizeAny(item))
		}

		return output
	default:
		rv := reflect.ValueOf(input)
		if rv.IsValid() && rv.Kind() == reflect.Map {
			output := map[string]any{}
			iter := rv.MapRange()
			for iter.Next() {
				key := fmt.Sprint(iter.Key().Interface())
				if isSensitiveKey(key) {
					output[key] = "[REDACTED]"
					continue
				}

				output[key] = sanitizeAny(iter.Value().Interface())
			}

			return output
		}

		return input
	}
}

func isSensitiveKey(key string) bool {
	normalized := strings.ToLower(strings.TrimSpace(key))
	if normalized == "" {
		return false
	}

	switch normalized {
	case "key_algorithm", "fingerprint", "credential_id", "checksum_sha256":
		return false
	}

	return strings.Contains(normalized, "password") ||
		strings.Contains(normalized, "passphrase") ||
		strings.Contains(normalized, "secret") ||
		strings.Contains(normalized, "token") ||
		normalized == "authorization" ||
		normalized == "access_key"
}
