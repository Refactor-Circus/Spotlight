VERDICT: PASS

Security review, round 1. No findings at or above minor.

Checked: /track auth and guards, allowlist, body size, rate limit, message_id ownership; policies and default-deny on events, destinations and forget routes and MCP tools; redaction on all paths; HMAC ip and session hashing; secrets kept in channel credentials and scrubbed from ledger and errors; Elasticsearch/Segment forget; no raw SQL; client cannot set user, context, time or id.

Nits (not blocking):
- context.user_agent is stored with no length cap.
- Replay --user filter matches user_id without user_type.
- 413 is checked after the body is read (ensureFits uses getContent()).
