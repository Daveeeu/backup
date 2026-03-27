# Resource Connection Test DNS Pinning

## What changed

- The resource connection test flow now resolves and validates the target host once, then carries a pinned `validated_ip` through the actual connect step.
- Database tests no longer build PDO DSNs from the original hostname when the host was validated as a hostname target.
- Storage endpoint tests keep the original hostname for request signing, TLS SNI, and certificate checks, but pin the actual socket connection to the validated IP with `CURLOPT_RESOLVE`.

## Database testers

- PostgreSQL:
  - uses `hostaddr=<validated_ip>` for the socket destination
  - keeps `host=<original_hostname>` when the original input was a hostname
  - this preserves `sslmode=verify-full` style hostname checks while avoiding a second DNS lookup
- MySQL:
  - connects directly to the validated IP
  - fails closed for hostname-verifying TLS modes such as `verify_identity`
  - current workspace resource settings do not model CA bundles / certificate pinning, so safe hostname-verifying MySQL test flows cannot be supported yet for hostname targets

## Storage testers

- Custom S3 / MinIO endpoints keep the original endpoint URL
- The HTTP client is forced onto the validated IP with `CURLOPT_RESOLVE`
- S3-style bucket hostnames such as `bucket.endpoint.example` are pinned as well when the SDK would use virtual-host addressing
- This closes the validation-to-connect TOCTOU gap without breaking:
  - request signing
  - `Host` header expectations
  - TLS server-name verification

## Fail-closed behavior

- Any A/AAAA answer in a blocked private or reserved range rejects the test, unless the target is explicitly allowlisted
- Hostname-based storage endpoint tests fail closed when PHP cURL DNS pinning support is unavailable
- Empty or unresolvable targets still fail before any outbound connection attempt

## Remaining limitations

- MySQL hostname-verifying TLS for hostname targets remains intentionally blocked until the resource model supports explicit CA / certificate verification settings
- Storage endpoint pinning relies on the PHP cURL extension; without it, hostname endpoint tests are rejected instead of falling back to a re-resolving client
