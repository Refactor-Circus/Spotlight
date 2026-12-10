# Tasks: Spotlight

All groups build in `Spotlight/` (package: Spotlight). `Trackable`, `TracksEvent` and `TrackedEventName` live in Spotlight (D-024); Spotlight requires tagged Keystone `^2.1`.

## Group 1: Wire the package into the suite
package: Spotlight
depends on: none
files: composer.json, bin/composer-local.php, testbench.yaml, phpunit.xml.dist, phpstan.neon.dist, phpstan.windows.neon, pint.json, .gitignore, .gitattributes, .editorconfig, .github/workflows/tests.yml, .github/workflows/update-changelog.yml, tests/Pest.php, tests/TestCase.php, tests/ArchTest.php, tests/Feature/ComposerTest.php, CLAUDE.md, AGENTS.md, ring-master.yml, docs/agent/product/roadmap.md, docs/agent/standards-feedback.md, workbench/**
criteria: 1

- [x] 1.1 Write tests/Feature/ComposerTest.php asserting the require list of criterion 1 (php ^8.5, Keen's laravel/framework and laravel/passport constraints, refactor-circus/keystone at the Trackable release, refactor-circus/impex ^2.1, refactor-circus/stretch ^1.0, D-023), no suggest, VCS repositories and local:install/local:update scripts equal to Keen's.
- [x] 1.2 Write composer.json per criterion 1 (require-dev: Keen's dev tools, Ringside, Standards; extra.laravel provider and Spotlight alias; Keen's scripts) and copy Keen's bin/composer-local.php, testbench.yaml, phpunit.xml.dist, phpstan configs, .gitattributes, .editorconfig, workbench and workflows with names changed to Spotlight, plus a `vendor/bin/ringside check` step and a client job (`npm ci && npm test && npm run typecheck && npm run build` in client/) in tests.yml.
- [x] 1.3 Write the gitignored composer.local.json with a path repository to the Keystone trackable-events job worktree (symlink, aliased to dev-main) ahead of sibling entries, and install with `COMPOSER=composer.local.json composer update` while that PR is open.
- [x] 1.4 Write tests/Pest.php (ArchPreset::register()), tests/TestCase.php on Keen's shape (Impex and Spotlight providers, in-memory sqlite, Impex + Spotlight migrations, queue.sync true, Http::fake() + preventStrayRequests(), a recording fake bound for Stretch's ClientContract), and tests/ArchTest.php with the php, security and refactorCircus presets.
- [x] 1.5 Run `vendor/bin/ringside install` then `vendor/bin/ringside sync`; write CLAUDE.md on Keen's shape with Spotlight's "Role in the suite", docs/agent/product/roadmap.md (v1 tracking; planned: identify/page calls, real-time delivery, aggregates), and the models/stored-identifiers uuid departure in docs/agent/standards-feedback.md.
- [x] 1.6 Run vendor/bin/pest; all green.

## Group 2: Package shape, config, models and migrations
package: Spotlight
depends on: 1
files: src/Spotlight.php, src/SpotlightServiceProvider.php, src/Facades/Spotlight.php, src/Support/Tables.php, src/Exceptions/SpotlightException.php, src/Exceptions/UnknownDestinationException.php, src/Http/Requests/Request.php, src/Mcp/Requests/Request.php, src/Mcp/SpotlightServer.php, src/Policies/Policy.php, src/Domains/DomainServiceProvider.php, src/Domains/TrackedEvent/TrackedEventServiceProvider.php, src/Domains/TrackedEvent/Models/**, src/Domains/TrackedEvent/Events/TrackedEvent*Event.php (lifecycle), src/Domains/TrackedEvent/Policies/**, src/Domains/Destination/DestinationServiceProvider.php, src/Domains/Destination/Models/**, src/Domains/Destination/Policies/**, database/factories/**, database/migrations/2026_12_10_000001_create_spotlight_tables.php, config/spotlight.php, tests/Feature/PackageShapeTest.php, tests/Feature/ConfigTest.php, tests/Feature/MigrationsTest.php, tests/Feature/ModelsTest.php
criteria: 2, 18

- [x] 2.1 Write tests: package registered with Keystone as `spotlight`; every config key and default of criterion 2 (destinations === [], client.events === [], limits.max_bytes 65536, delivery defaults, client.guards ['api']); migration columns, unique uuid and indexes of the Tables design; models' getTable() from spotlight.tables; TrackedEventModel lifecycle events fire; DestinationCursorModel lifecycle events fire; policies registered from spotlight.policies.
- [x] 2.2 Write config/spotlight.php with a banner per section and every key of criterion 2 (secrets for destinations documented as going to the Impex channel's credentials).
- [x] 2.3 Implement SpotlightServiceProvider, the Spotlight entry point and facade shell, Support\Tables, the exception base and UnknownDestinationException (forDestination()), and the Request, MCP request and Policy bases; DomainServiceProvider with the TrackedEvent and Destination providers.
- [x] 2.4 Implement TrackedEventModel (bigint id, uuid, morphTo user, casts, MassPrunable on occurred_at) and DestinationCursorModel with lifecycle events, policies, factories and the create migration.
- [x] 2.5 Run vendor/bin/pest; all green.

## Group 3: Capture and recording
package: Spotlight
depends on: 2
files: src/Domains/TrackedEvent/Services/EventCapture.php, src/Domains/TrackedEvent/Support/Redactor.php, src/Domains/TrackedEvent/Support/IpHash.php, src/Domains/TrackedEvent/Support/Reentrancy.php, src/Domains/TrackedEvent/Actions/RecordTrackedEventAction.php, src/Domains/TrackedEvent/Data/RecordTrackedEventData.php, src/Domains/TrackedEvent/Events/TrackedEventRecording*ActionEvent.php, src/Domains/TrackedEvent/Events/TrackedEventRecorded*ActionEvent.php, src/Domains/TrackedEvent/Jobs/RecordTrackedEventJob.php, src/Http/Middleware/CorrelateRequest.php, src/Support/Correlation.php, src/Domains/TrackedEvent/TrackedEventServiceProvider.php, src/Spotlight.php, src/Facades/Spotlight.php, tests/Fixtures/**, tests/Unit/RedactorTest.php, tests/Feature/Capture/**, tests/Feature/RecordTrackedEventActionTest.php, tests/Feature/CorrelateRequestTest.php, tests/Feature/AuditInterfacesTest.php
criteria: 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17

- [x] 3.1 Write tests/Fixtures (Trackable events, Polycart-shaped mapped event, throwing event and resolver) and tests for criteria 3–16: Trackable and mapped capture, no-user drop, ignore/own/disabled, listener wiring (no wildcard), each context key, correlation middleware, the redaction dataset and per-path secrets, Throwable swallowing with Exceptions::fake(), re-entrancy with finally, zero queries before push, queued vs sync, after-commit dispatch outside RefreshDatabase, job tries/backoff/failed()/payload, idempotent retry, the 64 KB cap on each server path; plus the record/track half of criterion 17 (UnauditedActionEvent).
- [x] 3.2 Implement Redactor (word-split matching, whole-word short keys, max_depth) and IpHash (HMAC with the app key).
- [x] 3.3 Implement Correlation and the spotlight.correlate middleware.
- [x] 3.4 Implement RecordTrackedEventData, RecordTrackedEventAction (insertOrIgnore on uuid, event pair implementing UnauditedActionEvent) and RecordTrackedEventJob (after commit, configured connection/queue, tries, backoff, failed()).
- [x] 3.5 Implement EventCapture (listeners on Trackable and each mapped class only; user resolution; mapped resolvers; ignore list and own-namespace skip; enabled flag; reentrancy flag; size cap; try/catch with report()) and Spotlight::track().
- [x] 3.6 Run vendor/bin/pest; all green.

## Group 4: Destinations, formatters and transports
package: Spotlight
depends on: 2
files: src/Domains/Destination/Contracts/Destination.php, src/Domains/Destination/Contracts/ForgetsUsers.php, src/Domains/Destination/Services/DestinationRegistry.php, src/Domains/Destination/Formatters/**, src/Domains/Destination/Transports/**, src/Domains/Destination/Support/EventFilter.php, src/Domains/Destination/DestinationServiceProvider.php, tests/Unit/EventFilterTest.php, tests/Feature/Destinations/**
criteria: 19, 21, 22, 23, 24, 25, 26

- [x] 4.1 Write tests: each configured destination resolves as Impex channel spotlight.{name} with the right transport, secret keys only in credentials (absent from Impex describe()/options), a stored Impex channel overrides, a host impex.channels entry is left alone; EventFilter table (*, exact, Prefix*, non-match); Segment /v1/batch payload, basic auth, 500 KB split, 32 KB skip-and-report, 429/5xx failed receipt; Stretch bulk body with _id = uuid; log transport; each transport records its own ledger message and no secret appears in ledger rows or reported exceptions; extend() with a custom formatter; unknown driver throws only on resolve, never at boot.
- [x] 4.2 Implement the Destination and ForgetsUsers contracts, EventFilter, and DestinationRegistry (singleton; config → Impex channels merged at boot; extend(); resolve() throwing UnknownDestinationException).
- [x] 4.3 Implement SegmentFormatter/SegmentTransport, ElasticsearchFormatter/ElasticsearchTransport (Stretch ClientContract bulk, ledger via MessageRecorder) and LogFormatter/LogTransport, registered with Impex::transports()->extend().
- [x] 4.4 Run vendor/bin/pest; all green.

## Group 5: Delivery flow and schedule
package: Spotlight
depends on: 3, 4
files: src/Domains/Destination/Flows/DeliverFlow.php, src/Domains/Destination/Batch/TrackedEventPageSource.php, src/Domains/Destination/Actions/ClaimWindowAction.php, src/Domains/Destination/Actions/AdvanceCursorAction.php, src/Domains/Destination/Actions/SendTrackedEventPageAction.php, src/Domains/Destination/Services/DeliverySchedule.php, src/Domains/Destination/DestinationServiceProvider.php, src/Spotlight.php, src/Facades/Spotlight.php, tests/Feature/Delivery/**
criteria: 12, 20, 21, 26

- [x] 5.1 Write tests with Impex::run() on the sync queue and Testing\Flows asserts: completed run advances the cursor; failing page leaves it and a rerun delivers; settle window respected; max_per_run cap; empty window doesn't block the next run; overlapping start skipped while last_run_id is unfinished; minute-slot idempotency dedupes a double fire; one schedule entry per destination; batch item payloads hold id bounds only (no event data); non-matching events skipped with cursor moving past; re-entrancy during delivery; good destination delivers beside a bad one.
- [x] 5.2 Implement TrackedEventPageSource, ClaimWindowAction, AdvanceCursorAction (monotonic), SendTrackedEventPageAction (formats the page, Impex::send, throws on failed receipt, run id in links) and DeliverFlow (handle(string $destination, ?array $window = null), batch()->tries(delivery.tries)->allowFailures(0)).
- [x] 5.3 Implement DeliverySchedule (one console Schedule entry per destination calling Impex::run with the minute-slot key and the unfinished-run skip) and Spotlight::extend()/destinations() on the entry point and facade.
- [x] 5.4 Run vendor/bin/pest; all green.

## Group 6: Replay, prune and forget
package: Spotlight
depends on: 5
files: src/Domains/Destination/Actions/ReplayDestinationAction.php, src/Domains/Destination/Data/ReplayDestinationData.php, src/Domains/Destination/Events/DestinationReplay*ActionEvent.php, src/Domains/Destination/Console/ReplayCommand.php, src/Domains/TrackedEvent/Actions/PruneTrackedEventsAction.php, src/Domains/TrackedEvent/Events/TrackedEventsPrun*ActionEvent.php, src/Domains/TrackedEvent/Actions/ForgetUserAction.php, src/Domains/TrackedEvent/Data/ForgetUserData.php, src/Domains/TrackedEvent/Events/UserForg*ActionEvent.php, src/Console/PruneCommand.php, src/Console/ForgetCommand.php, src/Domains/Destination/Transports/SegmentTransport.php, src/Domains/Destination/Transports/ElasticsearchTransport.php, src/SpotlightServiceProvider.php, src/Spotlight.php, src/Facades/Spotlight.php, tests/Feature/Commands/**, tests/Feature/ForgetUserActionTest.php, tests/Feature/AuditInterfacesTest.php
criteria: 17, 28, 29, 30

- [x] 6.1 Write tests: replay prints the run id, filters by since/until/event/user, refuses an unknown destination before any run, reads in bounded chunks, never moves the live cursor; prune chunks on occurred_at, null retention is a no-op, model:prune parity, undelivered rows pruned; forget deletes the user's rows in chunks, Stretch deleteByQuery on userId, Segment regulations request only with regulations_token + workspace, output lists unsupported destinations; forget/replay/prune action events do NOT implement UnauditedActionEvent (criterion 17).
- [x] 6.2 Implement ReplayDestinationAction and ReplayCommand.
- [x] 6.3 Implement PruneTrackedEventsAction and PruneCommand (pruneAll()).
- [x] 6.4 Implement ForgetUserAction, ForgetsUsers on the Segment and Elasticsearch transports (through Impex so calls are in the ledger), ForgetCommand and Spotlight::forget().
- [x] 6.5 Run vendor/bin/pest; all green.

## Group 7: HTTP API and MCP
package: Spotlight
depends on: 6
files: src/Domains/TrackedEvent/Http/**, src/Domains/TrackedEvent/Resources/TrackedEventResource.php, src/Domains/TrackedEvent/Actions/TrackEventAction.php, src/Domains/TrackedEvent/Data/TrackEventData.php, src/Domains/TrackedEvent/Events/EventTrack*ActionEvent.php, src/Domains/TrackedEvent/Actions/ListTrackedEventsAction.php, src/Domains/TrackedEvent/Actions/ShowTrackedEventAction.php, src/Domains/TrackedEvent/Data/ListTrackedEventsData.php, src/Domains/TrackedEvent/Mcp/**, src/Domains/TrackedEvent/routes.php, src/Domains/Destination/Http/**, src/Domains/Destination/Resources/DestinationResource.php, src/Domains/Destination/Actions/ListDestinationsAction.php, src/Domains/Destination/Mcp/**, src/Domains/Destination/routes.php, src/Mcp/SpotlightServer.php, src/SpotlightServiceProvider.php, tests/Feature/Http/**, tests/Feature/Mcp/**
criteria: 17, 27, 31, 32, 33

- [x] 7.1 Write tests: POST /track (202 + id, 401, allowlist 422, count/depth 422, body 413 before validation, per-user rate limit with Retry-After and reset, message_id dedupe per user / 422 across users / non-uuid 422, ignored client fields, context.source = client, middleware follows client.guards, TrackEvent action events unaudited); GET events (filters, cursor pagination, per_page cap, to-before-from 422), show event, GET destinations (exact keys, cursor, behind, last run), POST users/forget; 401/403/200 per route, no default role grants, own-filter still 403; uuid exposed and bigint id hidden; each MCP tool equals its route's data and error field.
- [x] 7.2 Implement TrackEventData/TrackEventAction, the track request (size guard, rate limiter, guards from config) and controller.
- [x] 7.3 Implement list/show events and list destinations actions, requests, controllers, TrackedEventResource and DestinationResource, the forget request, and routes.php for both domains in the configured group with spotlight.correlate.
- [x] 7.4 Implement the five MCP tools on SpotlightServer.
- [x] 7.5 Run vendor/bin/pest; all green.

## Group 8: OpenAPI and TypeScript client
package: Spotlight
depends on: 7
files: openapi.json, client/**, tests/Feature/OpenApiTest.php, tests/Feature/ClientTest.php, composer.json
criteria: 34, 35

- [x] 8.1 Write OpenApiTest (in-memory regeneration equals the committed file; every route of criteria 31 and 32 present) and ClientTest (generated files match a fresh generation; entry exports track and useTracking), and client Vitest tests (track() body, useTracking() reuses one message_id across a retry, errors don't throw into the caller).
- [x] 8.2 Generate openapi.json and @refactor-circus/spotlight-client (Keen's generator setup and composer client script), and write track() and useTracking() in the client entry.
- [x] 8.3 Run `npm ci && npm test && npm run typecheck && npm run build` in client/ and vendor/bin/pest; all green.

## Group 9: Fake, README and Boost skill
package: Spotlight
depends on: 8
files: src/Testing/SpotlightFake.php, src/Spotlight.php, src/Facades/Spotlight.php, README.md, CHANGELOG.md, resources/boost/skills/**, tests/Feature/FakeTest.php, tests/Feature/FacadeTest.php, tests/Feature/DocsTest.php, tests/Feature/BoostSkillTest.php
criteria: 36, 37, 38, 39

- [x] 9.1 Write tests: facade @method docblock matches the implementation and BackedEnum names stored as values; the fake stores/sends/starts nothing, runs resolution, redaction, size cap and filters, and each assertion passes and fails; DocsTest phrases for every README topic of criterion 38 and config key, and README samples reference existing classes; the Boost skill exists, names the facade methods and config keys, and is current.
- [x] 9.2 Implement SpotlightFake and Spotlight::fake() with assertTracked, assertNotTracked, assertNothingTracked and assertSentTo.
- [x] 9.3 Write README.md (every topic of criterion 38, including Impex's scheduler and impex:tick, the settle window, and the ledger body policy) and CHANGELOG.md, then generate the Boost skill with the package-generate-skill approach.
- [x] 9.4 Run vendor/bin/pest; all green.

## Group 10: Rework 1: configurable secret keys for custom drivers
depends on: 9
files: config/spotlight.php, src/Domains/Destination/Services/DestinationRegistry.php, src/Spotlight.php, src/Facades/Spotlight.php, tests/Feature/Destinations/SecretKeysTest.php, tests/Feature/ConfigTest.php, README.md, resources/boost/skills/spotlight/SKILL.md
criteria: 2, 22, 36, 38

- [x] 10.1 Write tests: a custom driver registered with `Spotlight::extend()` whose destination entry has `api_key` keeps it out of the Impex channel options and `describe()` when `api_key` is listed in `spotlight.delivery.secret_keys` or passed to `extend()`, and it reaches the transport through credentials; built-in `write_key`/`regulations_token` still routed; config default `secret_keys` is `[]` (D-030).
- [x] 10.2 Add `spotlight.delivery.secret_keys` (banner documents it), the optional secret-keys argument on `Spotlight::extend()` (facade @method updated), and route the merged list in `DestinationRegistry`; update README and the Boost skill.
- [x] 10.3 Run vendor/bin/pest; all green.

## Group 11: Rework 2: hash the session id
depends on: 10
files: src/Domains/TrackedEvent/Services/EventCapture.php, tests/Feature/Capture/ContextTest.php, README.md, resources/boost/skills/spotlight/SKILL.md
criteria: 8, 38

- [x] 11.1 Write tests: with a session, `context.session_id` equals `hash_hmac('sha256', <session id>, <app key>)` and never the raw id; the same session gives the same value across events; no session, no key (D-029).
- [x] 11.2 Hash the session id in EventCapture with the same keyed HMAC helper as the ip; document it (and the APP_KEY rotation note) in README and the Boost skill.
- [x] 11.3 Run vendor/bin/pest; all green.

## Group 12: Rework 3: build on Keystone 3, Keen 3 and Impex 3
depends on: 11
files: composer.json, composer.local.json, testbench.yaml, src/, tests/, config/spotlight.php, README.md, CHANGELOG.md, UPGRADE.md, resources/boost/skills/spotlight/SKILL.md, workbench/, openapi.json, client/
criteria: 39, 40, 41, 42

- [ ] 12.1 Write tests: AuditInterfacesTest imports Keen's `UnauditedActionEvent`; history permission tests (D-033); a scan that no removed Keystone API name remains (D-031).
- [ ] 12.2 Move the constraints and imports to v3 (D-031), load Keen in the base TestCase (D-032), register the history rule and the `spotlight.audit.view` ability (D-033), fix route/tool tests per D-034; regenerate openapi/client if a stale-file test asks; update README, CHANGELOG, the Boost skill.
- [ ] 12.3 Run vendor/bin/pest; all green.
