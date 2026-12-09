VERDICT: PASS

Security review, whole diff. No findings at or above minor.

Checked: every HTTP route and MCP tool is authorized (policies for events, destinations and forget; client.guards plus the allowlist for track). Rate limit and size checks run before validation. Redaction, size limit and idempotent insert apply on every capture path. Secret driver keys go to channel credentials and are scrubbed from ledger rows and errors. Segment and Elasticsearch forget scope by user type and key, and an unknown user_type is never autoloaded. session_id and ip are HMACs keyed by the app key (D-029, D-014), so the earlier open decision is settled in code. Resources never expose the bigint id or destination config.

Nits (listed in the PR, no round):
- PageQuery::narrow() does not escape % and _ in a LIKE prefix; matches() re-filters in PHP, so results stay correct.
- GET events/{event} and show-spotlight-event-tool load the event before the permission check, so a caller without permission sees 404 for an unknown uuid and 403 for a real one. Uuids are unguessable, so the leak is negligible.
- IpHash uses the app key directly as the HMAC key for both ip and session id; a distinct context label per use would separate the domains.
