# Agent Credential Incident Response

## Purpose

Use this flow when an agent credential is suspected to be lost, copied, or otherwise compromised.

## Supported operator actions

- List credentials for a workspace agent from `/app/agents`
- Issue a replacement credential
- Revoke a specific credential
- Review `last_used_at`, issuance source, and superseded status

## Domain rules

- The platform keeps at most `AGENT_MAX_ACTIVE_CREDENTIALS` usable credentials per agent.
- Default limit: `2`
- A newly issued replacement credential does not immediately revoke the previous one.
- The previous credential becomes `superseded` while the cutover is pending.
- Once the replacement credential checks in successfully, the previous credential is revoked with reason `rotated`.
- A manually revoked credential fails authentication immediately.

## Recommended cutover flow

1. Open `/app/agents` and select the affected agent.
2. Issue a replacement credential.
3. Copy the one-time secret into the agent state or your secret distribution workflow.
4. Let the agent reconnect with the new credential.
5. Verify that the previous credential moved to `superseded` and then to revoked status if cutover completed.
6. Revoke any leftover credential that should no longer authenticate.

## Immediate containment flow

Use this when you believe the active credential is compromised and must be blocked immediately.

1. Issue a replacement credential if you still control the agent host.
2. Update the on-disk agent state with the new credential before the next reconnect if possible.
3. Revoke the compromised credential.
4. Watch the agent heartbeat.
5. If the agent does not reconnect, re-run the state update or re-register the agent.

## Agent runtime behavior

- If the control plane rejects the credential with `agent_credential_revoked`, `agent_credential_superseded`, or `agent_credential_expired`, the agent tries to reload the local `state.json`.
- If the on-disk credential changed, the agent retries with the updated credential without a process restart.
- If no updated credential is available, the agent logs a clear auth failure and remains unable to reconnect until the state is fixed.

## Audit trail

The backend records:

- `agent.credential.rotated`
- `agent.credential.revoked`

Operator-driven events include the acting user and workspace context.

## Recovery fallback

If no valid credential can be restored:

1. Revoke remaining stale credentials.
2. Issue a new agent registration token.
3. Re-register the agent.
4. Confirm the new credential appears in `/app/agents`.
