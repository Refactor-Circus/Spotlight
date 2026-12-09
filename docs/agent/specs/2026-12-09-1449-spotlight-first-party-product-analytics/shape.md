# Spotlight — Shaping Notes

## Scope

Create `refactor-circus/spotlight` (`RefactorCircus\Spotlight`), the suite's first-party product analytics package. It records Segment-style **track** events for signed-in users in our own database and fans each event out to configurable destinations. Checkout doesn't exist yet: the point is that checkout (or any package) is tracked later just by its events implementing Keystone's `Trackable`.

In scope:

- **Scaffold.** Scaffolded by `ringside new-package` per `new_packages`, with the Keystone conventions: registered as package `spotlight`, domain modules, `config/spotlight.php`, configurable tables `spotlight.tables`, PHP `^8.5`, requires Keystone only.
- **Capture (domain `TrackedEvent`).**
  - Listens on Keystone's `Trackable` interface (from the Keystone spec, below). Any dispatched event implementing it is recorded under `trackAs()`, with `trackProperties()` for its user `trackUser()`.
  - Listens on Keystone's `ActionFinishedEvent` for **config-mapped** events it doesn't own: `spotlight.events` maps an event class to a track name (and an optional property resolver), so existing Polycart cart events can be tracked with no change to Polycart. Keen hooks into actions the same way.
  - **Signed-in users only.** An event with no user is dropped silently and never stored.
  - Context stamped on every event: surface (Keystone `Surface`), session id, a per-request correlation id (Spotlight middleware, added to the JSON API group and pushable onto the host's `web`/`api` groups via config), user agent, hashed ip (opt-in).
  - **Redaction.** Property keys that name secrets (password, token, secret, code, card, cvv, …, plus `spotlight.redact`) are dropped at any depth before storage. Values that aren't scalar are reduced to their type.
  - Recording is cheap on the request: the write and the fan-out run on the queue (`spotlight.queue`), with a `sync` option for tests and small apps.
- **Storage.** A `spotlight_tracked_events` table: uuid primary key (doubles as Segment `messageId`, so every destination can de-duplicate retries), `user_type`/`user_id`, `event` name, `properties` json, `context` json, `occurred_at`, indexed for user, event, time. The database is the source of truth. Destinations are copies.
- **Fan-out (domain `Destination`).**
  - A `Destination` contract (`send(TrackedEventModel): void`, plus a batch form) and a driver manager. `spotlight.destinations` names each destination, with its driver, credentials and an event filter (`['*']` or names/prefixes).
  - Drivers in v1: `segment` (Track API over Laravel's HTTP client, no SDK, `messageId` = uuid, `userId` = configurable user key), `elasticsearch` (bulk index, only when `refactor-circus/stretch` or a configured ES host is present; suggested, never required), `log` (for local work). Custom drivers through `Spotlight::extend('name', fn …)`.
  - **One queued job per (event, destination)**, with retries and backoff. One destination failing never blocks another or the stored row. Delivery state is tracked per destination in a `spotlight_deliveries` table (pending / delivered / failed, attempts, last error), so failures are visible and retryable.
- **Commands.**
  - `spotlight:replay {destination} --since= --until= --event=`: re-send stored events to a destination (backfill a newly added one, or retry failures with `--failed`).
  - `spotlight:prune`: delete events older than `spotlight.retention_days` (default 365, `null` keeps forever). Scheduled through `Prunable`.
- **Client-side tracking.** `POST {prefix}/track` for steps that never reach PHP (page viewed, checkout step viewed). Authenticated only. The event name must be on `spotlight.client_events` (an allowlist; empty by default, so the endpoint records nothing until configured). Properties are validated (size and depth limits) and redacted. Rate-limited.
- **Read surfaces.** JSON API and MCP tools to list and show tracked events (filter by user, event, time range) and list deliveries and their state, behind a `SpotlightPolicy`-style permission (`spotlight.events.view`) through Keystone authorization. Committed `openapi.json`, generated `@refactor-circus/spotlight-client`, which also exports a framework-free `track(event, properties)` and a `useTracking()` Nuxt composable (user decision). Boost skill and README.
- **Public API.** A `Spotlight` facade with `Spotlight::track(string $event, array $properties = [], ?Authenticatable $user = null)` for application code that has no event class, plus `Spotlight::extend()` and `Spotlight::fake()` with assertions (`assertTracked`, `assertNotTracked`, `assertSent`) for host tests.

Out of scope: anonymous tracking and identity stitching, page/identify/group calls beyond `track`, checkout itself, dashboards or funnel UI (no Atrium module in v1), destination webhooks.

## Decisions

- D-001: the spec lives at the workspace root because Spotlight doesn't exist yet, as with Guardian (D-001 there). The workspace root isn't a git repository, so this spec was created by hand in `docs/agent/specs/` rather than with `ringside spec new` (which now needs a job worktree), and `ringside spec commit` has nothing to commit. (Process note, 2026-12-09.)
- D-002: the opt-in contract lives in **Keystone**, not Spotlight, so no package depends on Spotlight (architecture/dependencies; Atrium D-017 "no package knows another"). Keystone gets `Contracts\Trackable`, a `Concerns\TracksEvent` default trait and a `TrackedEventName` string enum of Segment e-commerce spec names (Product Viewed, Product Added, Cart Viewed, Checkout Started, Checkout Step Viewed, Payment Info Entered, Order Completed, …). That work is a **separate Keystone spec** that must merge first (one package per spec). Without Spotlight installed, `Trackable` events are ordinary events and cost nothing.
- D-003: Spotlight listens on interfaces (`Trackable`, `ActionFinishedEvent`), the way Keen does, and never on a `*` wildcard. This keeps the cost off every other event in the app.
- D-004: only signed-in users are tracked (user, 2026-12-09). No anonymous id, no cookie, no identity stitching.
- D-005: our database is the source of truth, and destinations are pluggable copies (user, 2026-12-09). Elasticsearch and Segment are drivers. Stretch is suggested, not required.
- D-006: Spotlight's table is separate from Keen's audit log. Keen is append-only and hash-chained for compliance; analytics is high-volume, prunable and redacted differently.
- D-007: the browser helper ships in `@refactor-circus/spotlight-client` (`track()` + `useTracking()`), not in Headless's Nuxt layer (user, 2026-12-09).
- D-008: package name **Spotlight** (user, 2026-12-09).
- D-009: open for spec review: whether config-mapped events listen only on `ActionFinishedEvent` (rolled-back work never tracked) or on any event class (covers vendor events that aren't Keystone actions). Proposed: any class, with `ActionFinishedEvent` events naturally after commit.
- D-010: open for spec review: whether the client `/track` endpoint stays authenticated-only through Passport `auth:api` like the rest of the JSON API, or also accepts the host's `web` session (Nuxt SSR on the same domain). Proposed: guard list from config, default `['api']`.

## Context

- **Depends on (merged first):** Keystone `trackable-events` (contract, trait, enum). Shape it next, in Keystone.
- **Followed by (optional, separate specs):** Polycart can implement `Trackable` on its cart action events (or users rely on the config map). The future checkout package implements `Trackable` on its events from day one.
- **Product:** no product mission/roadmap files exist yet beyond `ring-master.md`. Spotlight is a new roadmap item: analytics through to checkout.
- **References:** see `references.md`.
- **Visuals:** none. No UI in v1.

## Standards

- architecture/configuration: `config/spotlight.php` with banners; destinations, events map, client allowlist, redaction, retention, queue, tables; safe defaults (allowlist empty, ip hashing off, no destinations).
- architecture/container-bindings: `Destination` contract, driver manager singleton, Segment/ES clients behind adapters.
- architecture/dependencies: requires Keystone only; Stretch suggested behind `class_exists()`; no package depends on Spotlight.
- architecture/domain-modules: `Domains/TrackedEvent`, `Domains/Destination` (deliveries).
- architecture/naming: `TrackedEventModel`, `RecordTrackedEventAction`, `TrackedEventRecordedActionEvent`, …
- architecture/public-api: `Spotlight` facade (`track`, `extend`, `fake`), final classes, documented extension points (custom drivers).
- architecture/service-providers: provider shape, publish tags, commands behind `runningInConsole()`, middleware registration.
- actions/actions-events: record / deliver / replay / prune actions and their event pairs. Spotlight's own action events must not track themselves (guard against loops).
- actions/domain-guards: client event allowlist, property limits.
- data/data-objects, data/value-objects: `RecordTrackedEventData`, `TrackEventData`, destination config value objects, delivery-status enum.
- errors/exceptions: `SpotlightException` base, `DestinationException::forDriver()`, unknown driver.
- http/authorization, http/request-persist, http/resources, http/routes: read API, `/track` endpoint, resources shared by API and MCP.
- models/models, models/migrations, models/lifecycle-events, models/stored-identifiers: two models and tables; host users by route key; uuid as the public identifier.
- testing/arch-tests, testing/test-layers: ArchTest preset, behaviour tested at the actions, `Spotlight::fake()` tested.
