package controlplane

import "fmt"

var credentialFailureCodes = map[string]struct{}{
	"agent_credential_invalid":    {},
	"agent_credential_revoked":    {},
	"agent_credential_superseded": {},
	"agent_credential_expired":    {},
	"agent_credentials_missing":   {},
}

type RequestError struct {
	Path      string
	Status    int
	Message   string
	Code      string
	Errors    map[string][]string
	Meta      map[string]any
	Retryable bool
	Err       error
}

func (err *RequestError) Error() string {
	switch {
	case err.Err != nil:
		return fmt.Sprintf("control plane request %s failed: %v", err.Path, err.Err)
	case err.Status > 0 && err.Message != "":
		return fmt.Sprintf("control plane request %s failed: %s (status %d)", err.Path, err.Message, err.Status)
	case err.Status > 0:
		return fmt.Sprintf("control plane request %s failed with status %d", err.Path, err.Status)
	default:
		return fmt.Sprintf("control plane request %s failed", err.Path)
	}
}

func IsRetryable(err error) bool {
	requestError, ok := err.(*RequestError)
	if !ok {
		return false
	}

	return requestError.Retryable
}

func ErrorCode(err error) string {
	requestError, ok := err.(*RequestError)
	if !ok {
		return ""
	}

	return requestError.Code
}

func IsCredentialFailure(err error) bool {
	_, ok := credentialFailureCodes[ErrorCode(err)]

	return ok
}
