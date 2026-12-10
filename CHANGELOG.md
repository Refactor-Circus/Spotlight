# Release Notes

## [Unreleased](https://github.com/refactor-circus/spotlight/commits/main)

To be released as v3.0.0: the first release of Spotlight, first-party product analytics for the Refactor Circus suite, versioned with the rest of the v3 suite (Keystone, Keen and Impex 3).

### Added

- `Contracts\Trackable`, `Concerns\TracksEvent` and the `Enums\TrackedEventName` enum of Segment e-commerce v2 names: any event that implements `Trackable` is tracked for its user.
- The `spotlight.events` map, which tracks any event class without changing it, named directly or with an invokable or `[Class::class, 'method']` properties resolver; and `spotlight.ignore`.
- `Spotlight::track()` for events that are not dispatched; a `BackedEnum` name is stored as its value.
- Signed-in users only: an event with no user stores nothing.
- Capture with no database work on the request, written by a queued `RecordTrackedEventJob` after any open transaction commits (or inline with `spotlight.queue.sync`), idempotent on the event's uuid. Failures are reported, never thrown to the host.
- Key-based redaction on every path into storage, extended by `spotlight.redact`; a 64 KB `spotlight.limits.max_bytes` cap; an opt-in HMAC of the ip (`spotlight.context.hash_ip`).
- Context on every event: surface (`web` from a browser Passport signed in with its cookie, `api` with an access token, as Keystone 3.0.1 names them), correlation id, session id, user agent, owning package and source event. The `spotlight.correlate` middleware sets and echoes `X-Correlation-Id`.
- Delivery through Impex: each of `spotlight.destinations` is an Impex outbound channel `spotlight.{name}`, drained on its own schedule by a `spotlight-deliver` run with a per-destination cursor, a settle window and Impex's ledger. Bundled `segment`, `elasticsearch` (through Stretch) and `log` drivers; custom ones with `Spotlight::extend()` and `Impex::transports()->extend()`. `Spotlight::destinations()` returns the destination registry.
- `spotlight:replay`, `spotlight:prune` (with `spotlight.retention_days`, and `model:prune`) and `spotlight:forget`, which also asks Elasticsearch and Segment to forget the user; `Spotlight::forget()`.
- The JSON API: `POST {prefix}/track` (allowlist, size and depth limits, per-user rate limit, `message_id` dedupe), `GET {prefix}/events`, `GET {prefix}/events/{event}`, `GET {prefix}/destinations` and `POST {prefix}/users/forget`, authorized by the `spotlight.events.view`, `spotlight.destinations.view` and `spotlight.users.forget` permissions, granted to no role by default.
- The MCP server, with `list-spotlight-events-tool`, `show-spotlight-event-tool`, `list-spotlight-destinations-tool`, `track-spotlight-event-tool` and `forget-spotlight-user-tool`.
- `openapi.json` and the `@refactor-circus/spotlight-client` TypeScript package, with `track()` and the `useTracking()` Nuxt composable.
- `Spotlight::fake()` for host tests, with `assertTracked()`, `assertNotTracked()`, `assertNothingTracked()` and `assertSentTo()`.
- The `spotlight-development` Boost skill.
- Built on the v3 suite: requires `refactor-circus/keystone` `^3.0`, `refactor-circus/keen` `^3.0` and `refactor-circus/impex` `^3.0`. The record and track action events implement Keen's `RefactorCircus\Keen\Contracts\UnauditedActionEvent`, so Keen audits only replay, prune and forget.
- Spotlight's history, which Keen serves at `GET {prefix}/history` (`spotlight.history.index`) and as `list-spotlight-history-tool`: guests are refused, the whole history needs the new `spotlight.audit.view` permission (granted to no role), and one record's history needs `view` on the record (`viewAny` on its class once it is gone).
