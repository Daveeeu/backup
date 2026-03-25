package version

import "fmt"

var (
	Version = "dev"
	Commit  = "none"
	BuiltAt = "unknown"
)

func String() string {
	return fmt.Sprintf("%s (%s, %s)", Version, Commit, BuiltAt)
}
