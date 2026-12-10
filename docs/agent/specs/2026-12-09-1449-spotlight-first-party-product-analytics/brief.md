Risk: high

## What changed
Spotlight goes from a placeholder to a full package (about 247 files, 22k lines added), built on the v3 suite.
- **Capture:** a `Trackable` contract, a `TracksEvent` trait and a `TrackedEventName` enum. A config events map covers non-`Trackable` events. `EventCapture` listens only for those classes (no wildcard), redacts properties, enforces size limits, builds the context and queues `RecordTrackedEventJob` after commit. It never breaks the host.
- **Storage:** a new migration for `spotlight_tracked_events` and `spotlight_destination_cursors`, with a `MassPrunable` model.
- **Delivery:** per-destination Impex channels `spotlight.{name}`, with Segment, Elasticsearch (through Stretch) and log transports, custom `extend()` formatters, and a `spotlight-deliver` Impex flow. The flow claims a settled id window, sends pages in batches and advances the cursor. It is scheduled per destination.
- **Surfaces:** HTTP routes `POST /track`, `GET /events`, `GET /events/{event}`, `GET /destinations` and `POST /users/forget`. The same operations are exposed as MCP tools. There are three commands (`spotlight:replay`, `spotlight:prune`, `spotlight:forget`), the `Spotlight` facade with `fake()`, and `openapi.json`.
- **Suite 3:** `composer.json` requires Keystone, Impex and Keen `^3.0` (Stretch `^1.0`). Spotlight registers `Keen::authorizeHistory('spotlight', ...)` in its provider.
- **Client and docs:** a generated TS client with `track()` and `useTracking()` (Vitest), the README, a Boost skill and CI.

## Why
Suite apps want Segment-style product analytics that they own. Events are recorded in the app's own database, for signed-in users only. They are delivered through Impex to Segment, Elasticsearch or a custom destination.
- D-015: delivery goes through Impex.
- D-012: Elasticsearch goes through Stretch.
- D-014: the ip hash is opt-in.
- D-016: `message_id` makes client duplicates idempotent.
- D-017: forget reaches destinations that can erase.
- D-018: server-side properties are size-capped.
- D-019: Keen audits only the admin actions.
- D-021: `/track` runs on the `client.guards` guards.
- D-024: `Trackable` lives in Spotlight.
- D-029: `session_id` is an HMAC.
- D-031 to D-034: build on Keystone, Keen and Impex 3.

## Look at
- `src/Domains/TrackedEvent/Services/EventCapture.php:1`: the hot path. Check the no-DB guarantee, the catch-all `Throwable` handling, the re-entrancy guard and the redaction and size-limit order.
- `src/Domains/Destination/Flows/DeliverFlow.php:1`: window claim, batch pages and cursor advance. Look for lost or duplicated events and for stuck runs.
- `src/Domains/Destination/Services/DestinationRegistry.php:1`: merging channels into Impex config, secrets in `credentials` rather than `options`, and the unknown-driver behaviour.
- `src/Domains/TrackedEvent/Support/Redactor.php:1`: key matching rules. A false negative leaks PII.
- `database/migrations/2026_12_10_000001_create_spotlight_tables.php:1` and `config/spotlight.php:1`: schema and public config contract.

## Tested
- The round-1 gate passed: `composer test` ran PHPStan, Pint and Pest (708 tests, 100% coverage), and the lint and ringside checks passed.
- Every acceptance criterion maps to tests in `round-1/gate.md`.
- Capture (3 to 17): `tests/Feature/Capture/*`, `Unit/RedactorTest`, `RecordTrackedEventActionTest`, `AuditInterfacesTest`.
- Delivery and destinations (18 to 27): `Delivery/*`, `Destinations/*`, `MigrationsTest`, `Http/DestinationsTest`.
- Commands (28 to 30): `Commands/*`, `ForgetUserActionTest`.
- HTTP and MCP (31 to 33): `Http/*`, `Mcp/ParityTest`.
- Contracts and docs (34 to 39): `OpenApiTest`, `ClientTest` and `client/tests/index.test.ts`, `FacadeTest`, `FakeTest`, `DocsTest`, `BoostSkillTest`.
- The v3 addendum (composer requires, Keen history) is covered by `ComposerTest`, `PackageShapeTest` and `NoKeystoneV2ApisTest`.

## Risks
- Large new public surface: config, routes, MCP tools and migration. The permissions are granted to no role by default.
- Stored properties may hold PII. Redaction is key-based only, so emails in free text are not caught. Impex ledger bodies keep failures, and neither forget nor prune edits the ledger.
- A record transaction held longer than `settle_seconds` could be skipped by delivery.
- Delivery latency is up to about a minute plus the settle window.
- Segment forget needs a separate regulations token and workspace.
- `composer.json` and the GitHub workflows changed. Confirm that the `^3.0` suite releases are tagged.
- The migration `2026_12_10_000001_create_spotlight_tables.php` is dated one day ahead.
- Findings left: none (gate PASS). No packages are broken. Nits: 4.
