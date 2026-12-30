# Release Notes

## [Unreleased](https://github.com/Refactor-Circus/Spotlight/compare/v4.0.1...HEAD)

Event pages are sent from the queue, and count as delivered only once they have arrived. See [UPGRADE.md](UPGRADE.md).

### Breaking

- Requires `refactor-circus/impex` `^5.0`, which queues every outbound send. `main` is aliased as `5.0.x-dev`.
- Custom transports implement Impex 5's `Transport`: `endpoint()`, and a `send()` that returns a `TransportResult` and records nothing.
- `ForgetsUsers::forget()` takes the user's ids at the destination, from the new `userIds()`, and returns the new `ForgetResult` instead of Impex's `Receipt`.
- A destination's formatter runs at each attempt to send a page, not once when the page is cut.
- A page kept in Impex's ledger by Spotlight 4 can't be replayed from there. Use `spotlight:replay`.
- `spotlight.delivery.tries` is the page's channel retry, spaced by `impex.outbound.retry.backoff`. A delivery run stays unfinished while a page is being retried.

### Added

- The `spotlight-page` flow on every destination's channel, which sends one page, with capture off, and then tells the delivery run.
- The `spotlight-forget-again` flow, which asks a destination a second time to forget a user when a page may have been on its way to it.

### Changed

- Impex holds a page as event ids, not events. A forgotten or pruned event is in no later attempt, whether a retry, a queued page, the next run or a replay from Impex's message page.
- The built-in transports record a failure by its status and type, no longer with the destination's answer or a refused document's reason, which may quote an event.
- A page Segment refuses as it is (400, 413, 415 or 422) is not sent again by the same run.
- Elasticsearch, Segment and log errors are scrubbed of credentials before Impex records them, on the page's message and on its run.

## [v4.0.1](https://github.com/Refactor-Circus/Spotlight/compare/v4.0.0...v4.0.1) - 2026-12-30

Released as v4.0.1, a patch release with no change for consumers.

### Changed

- Development tooling: the agent workflow plugin and its shared standards package are no longer dev dependencies (`require-dev`, the Composer repositories and plugins, CI, `.gitignore` and the agent hooks), and `AGENTS.md` points only at the package's own standards in `docs/agent/`.
- The old agent spec records under `docs/agent/specs/` are removed; git history keeps them.

## [v4.0.0](https://github.com/Refactor-Circus/Spotlight/compare/v3.1.0...v4.0.0) - 2026-12-21

Released as v4.0.0, a major release.

### Breaking

- Requires `refactor-circus/keystone` `^4.0`, `refactor-circus/impex` `^4.0` and `refactor-circus/stretch` `^1.2`. `main` is aliased as `4.0.x-dev`.
- Requires `refactor-circus/keen` `^4.0`. Spotlight serves its own history: `Keen::historyRoutes('spotlight')` in its route group and `Keen::historyTools('spotlight')` in `SpotlightServer::createContext()`, behind the new `spotlight.keen.history.routes` / `spotlight.keen.history.mcp` flags (both on by default, read strictly; add the `keen` section to a published `config/spotlight.php` and re-run `route:cache`). Keen's `keen.history.except` no longer applies; on the host drop `routes`, `mcp` and `except` from a published `config/keen.php` (Keen's "Upgrading to 4.0").

## [v3.1.0](https://github.com/Refactor-Circus/Spotlight/compare/v3.0.3...v3.1.0) - 2026-12-18

### Changed

- Spotlight no longer loads its migration from the package: the service provider only publishes it (`--tag="spotlight-migrations"`, or `--tag="spotlight"` with the config). Hosts publish it and run `php artisan migrate`. Tests and the workbench load Impex's, Keen's and Spotlight's migrations themselves.
- Requires `refactor-circus/keen` `^3.1`, up from `^3.0`. Keen 3.1 no longer loads its migrations either: hosts publish them with `php artisan vendor:publish --tag="keen-migrations"` before migrating.

### Upgrading

- **New installs**: `php artisan vendor:publish --tag="spotlight-migrations"` and `php artisan vendor:publish --tag="keen-migrations"`, then `php artisan migrate`.
  
- **Hosts that already ran the migration from the package** must not run `vendor:publish --tag="spotlight-migrations"`: it re-dates the file, and `migrate` would then try to create tables that already exist. Copy it with its original name instead, so the `migrations` table still matches it:
  
  ```bash
  cp vendor/refactor-circus/spotlight/database/migrations/*.php database/migrations/
  
  ```
- **Hosts that already ran Keen's migrations from the package** follow Keen's "Upgrading to v3.1.0" instead of publishing `keen-migrations`: they copy Keen's migrations by their original names, the same way.
  

## [v3.0.3](https://github.com/Refactor-Circus/Spotlight/compare/v3.0.2...v3.0.3) - 2026-12-10

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

## [v3.0.2](https://github.com/Refactor-Circus/Spotlight/compare/v3.0.1...v3.0.2) - 2026-12-10

### Changed

- Require Laravel `^13.46` (`laravel/framework`), up from `^13.35`.

### Fixed

- Composer could not install any Laravel 13 release: Packagist lists two advisories, `PKSA-4hy6-m98j-dz9f` and `PKSA-8qx3-n5y5-vvnd`, with version ranges that match every later release. `composer.json` now ignores those two IDs; the issues they describe were fixed in Laravel 13.27.0 and 12.1.1.
- Tests: the recording Stretch client implements Stretch's new `esql()`, and the track test expects the `api` surface.

## [v3.0.1](https://github.com/Refactor-Circus/Spotlight/compare/v3.0.0...v3.0.1) - 2026-12-09

### Changed

- An event's `context.surface` follows Keystone 3.0.1's `Surface`: `api` for the JSON API with a Passport access token (was `http`), `web` from a browser signed in by Passport's cookie. Tests and CHANGELOG follow; requires `refactor-circus/keystone` `^3.0.1`.

## [v3.0.0](https://github.com/Refactor-Circus/Spotlight/commits/v3.0.0) - 2026-12-09

Released as v3.0.0: the first release of Spotlight, first-party product analytics for the Refactor Circus suite, versioned with the rest of the v3 suite (Keystone, Keen and Impex 3).

### Added

- `Contracts\Trackable`, `Concerns\TracksEvent` and the `Enums\TrackedEventName` enum of Segment e-commerce v2 names: any event that implements `Trackable` is tracked for its user.
- The `spotlight.events` map, which tracks any event class without changing it, named directly or with an invokable or `[Class::class, 'method']` properties resolver; and `spotlight.ignore`.
- `Spotlight::track()` for events that are not dispatched; a `BackedEnum` name is stored as its value.
- Signed-in users only: an event with no user stores nothing.
- Capture with no database work on the request, written by a queued `RecordTrackedEventJob` after any open transaction commits (or inline with `spotlight.queue.sync`), idempotent on the event's uuid. Failures are reported, never thrown to the host.
- Key-based redaction on every path into storage, extended by `spotlight.redact`; a 64 KB `spotlight.limits.max_bytes` cap; an opt-in HMAC of the ip (`spotlight.context.hash_ip`).
- Context on every event: surface, correlation id, session id, user agent, owning package and source event. The `spotlight.correlate` middleware sets and echoes `X-Correlation-Id`.
- Delivery through Impex: each of `spotlight.destinations` is an Impex outbound channel `spotlight.{name}`, drained on its own schedule by a `spotlight-deliver` run with a per-destination cursor, a settle window and Impex's ledger. Bundled `segment`, `elasticsearch` (through Stretch) and `log` drivers; custom ones with `Spotlight::extend()` and `Impex::transports()->extend()`. `Spotlight::destinations()` returns the destination registry.
- `spotlight:replay`, `spotlight:prune` (with `spotlight.retention_days`, and `model:prune`) and `spotlight:forget`, which also asks Elasticsearch and Segment to forget the user; `Spotlight::forget()`.
- The JSON API: `POST {prefix}/track` (allowlist, size and depth limits, per-user rate limit, `message_id` dedupe), `GET {prefix}/events`, `GET {prefix}/events/{event}`, `GET {prefix}/destinations` and `POST {prefix}/users/forget`, authorized by the `spotlight.events.view`, `spotlight.destinations.view` and `spotlight.users.forget` permissions, granted to no role by default.
- The MCP server, with `list-spotlight-events-tool`, `show-spotlight-event-tool`, `list-spotlight-destinations-tool`, `track-spotlight-event-tool` and `forget-spotlight-user-tool`.
- `openapi.json` and the `@refactor-circus/spotlight-client` TypeScript package, with `track()` and the `useTracking()` Nuxt composable.
- `Spotlight::fake()` for host tests, with `assertTracked()`, `assertNotTracked()`, `assertNothingTracked()` and `assertSentTo()`.
- The `spotlight-development` Boost skill.
- Built on the v3 suite: requires `refactor-circus/keystone` `^3.0`, `refactor-circus/keen` `^3.0` and `refactor-circus/impex` `^3.0`. The record and track action events implement Keen's `RefactorCircus\Keen\Contracts\UnauditedActionEvent`, so Keen audits only replay, prune and forget.
- Spotlight's history, which Keen serves at `GET {prefix}/history` (`spotlight.history.index`) and as `list-spotlight-history-tool`: guests are refused, the whole history needs the new `spotlight.audit.view` permission (granted to no role), and one record's history needs `view` on the record (`viewAny` on its class once it is gone).
