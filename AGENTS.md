# Spotlight

This repository is a Laravel package. Keep the package focused, idiomatic, and easy for Laravel developers to install, test, and maintain.

## Package Conventions

- Use Laravel-native package APIs and the existing service provider shape before adding abstractions.
- Keep package names, namespaces, Composer metadata, publish tags, documentation, and examples aligned with `refactor-circus/spotlight`.
- Add only the files and dependencies needed for the package behavior being implemented.
- Prefer explicit Laravel package code over helper abstractions unless the extension point is real.
- Keep tests focused on observable package behavior through public APIs, service provider wiring, commands, routes, published resources, and documentation promises.

## Role in the suite

- Spotlight is the suite's first-party product analytics: it records what signed-in users do, in the host's own database, and delivers those events through Impex to destinations (Segment, Elasticsearch through Stretch, a log channel, or a custom one). It is registered with Keystone as package `spotlight`. No other package depends on it: a package is tracked just by its events implementing Keystone's `RefactorCircus\Keystone\Contracts\Trackable` (or the `TracksEvent` concern), or by the host naming an event class in `spotlight.events`. Spotlight never references the packages it tracks.
- Dependencies: `refactor-circus/keystone` (the release that ships `Trackable`, never `dev-main`), `refactor-circus/impex` (delivery, D-015), `refactor-circus/stretch` (Elasticsearch, D-012), `laravel/framework` and `laravel/passport` at Keen's constraints. It suggests nothing and requires neither Keen nor Guardian (`tests/ArchTest.php`): the redaction and ip-hash helpers are its own. `tests/Feature/ComposerTest.php` holds the require list, the VCS repositories and the `local:install`/`local:update` scripts.
- Code lives in `src/Domains/TrackedEvent` (capture, recording, the client `/track` path, list/show, prune, forget) and `src/Domains/Destination` (destinations as Impex channels, the delivery flow, formatters, transports, replay). Package-wide code (the `Spotlight` entry point and facade, `SpotlightFake`, the `spotlight.correlate` middleware, the prune and forget commands, exceptions) sits at the top level. Actions extend Keystone's `Action` with a starting and finished event pair; the high-volume record and track events implement `UnauditedActionEvent`, the administrative ones (forget, replay, prune) do not, so Keen audits them (D-019). Impex batch actions (`SendTrackedEventPageAction`, the window, cursor and page steps) are Impex actions, not Keystone actions.
- Capture: `EventCapture` listens only on `Trackable` and the mapped classes, never `Event::listen('*')`. It does no database or network work: it resolves the name, user and properties, redacts, applies `limits.max_bytes`, builds the context, assigns the uuid and `occurred_at`, then hands a `RecordTrackedEventData` to `RecordTrackedEventAction`, inline or through `RecordTrackedEventJob` after commit. It never breaks the host: any `Throwable` is reported and nothing is stored. Signed-in users only; an event without a user stores nothing.
- Delivery: each `spotlight.destinations` entry becomes the Impex outbound channel `spotlight.{name}`, secrets in its `credentials`, the rest in `options`. One scheduled `spotlight-deliver` Impex flow run per destination drains `(cursor, upper]` page by page with `batch()`; batch items hold id bounds only, never event data. Impex only accepts a page there (key `{run}:{from}-{to}`), as a list of event ids: `PageBuilder`, an Impex `MessageBuilder`, reads and formats the events inside each attempt, so event data is never in Impex and a deleted event is in no later attempt. Never put event data in a message, a run, an error or a recorded response; the channel's flow, `spotlight-page` (`PageFlow`), sends it with capture off (`DeliverPageAction`) and wakes the delivery run when the last page has arrived (`PageArrivedAction`). `CheckPagesAction` reads the pages' state from the ledger, so a lost signal or a failed page is found at the next look. `DeliverPageAction` refuses a message PageBuilder does not build. The cursor in `spotlight_destination_cursors` moves only when every page has arrived. Transports return a `TransportResult` with secrets scrubbed (`SecretScrubber`) and never record; only `forget()`, which is synchronous, records its own request. `ForgetUserAction` keeps this order: delete the rows, look for attempts in flight (`PagesInFlight`) and queue `spotlight-forget-again` when there may be one, then ask the destination. Impex runs and its ledger are the delivery state.
- Migrations: the provider only publishes `database/migrations` (tags `spotlight`, `spotlight-migrations`) and never calls `loadMigrationsFrom()`; hosts publish and run it.
- Tables: `spotlight_tracked_events` (bigint `id`, internal and only the delivery cursor; unique `uuid`, the public id) and `spotlight_destination_cursors`, named through `Support\Tables` from `spotlight.tables`, never as literals.
- Privacy: redaction is key-based only, the ip is stored only as an HMAC keyed by the app key when `context.hash_ip` is on, `retention_days` prunes, and `spotlight:forget` deletes a user's rows and asks each destination that can to forget them. No permission is granted to any role by default.
- Tests: `tests/TestCase.php` boots Passport, laravel/mcp, Impex and Spotlight on in-memory sqlite with Impex's, Keen's and Spotlight's migrations, which it loads itself (no package loads its own; `testbench.yaml` names them for the workbench), sets `spotlight.queue.sync` true, fakes HTTP with stray requests prevented, and binds `tests/Fixtures/RecordingStretchClient` as Stretch's `ClientContract`, so no test reaches Segment or Elasticsearch. Behaviour is tested at the actions, `EventCapture` and the flow; HTTP, MCP and commands test wiring only.
- Building against unreleased dependencies: `composer local:update` links every sibling checkout as a local git repository (committed code only) through the gitignored `composer.local.json`. To build against a sibling's job worktree, name it in the gitignored `composer.local.overrides.json` (see `bin/composer-local.php`) and run `composer local:update` again.

## Quick Commands

- Full validation: `composer test`
- Formatting check: `composer lint:check`
- Static analysis: `composer analyse`
- Pest tests: `composer test:unit`
- Workbench build: `composer build`
- Workbench server: `composer serve`
- Sibling checkouts instead of VCS: `composer local:install`

## Local Skills

- `package-scaffold`: use when adding package capabilities or wiring them through the service provider, including commands, migrations, routes, config, views, translations, assets, middleware, publish tags, workbench files, and console-only behavior.
- `package-testing`: use when adding or changing package tests with Pest 4/5 and Orchestra Testbench.
- `package-release`: use when preparing changelog, release notes, tags, or GitHub release workflow changes.
- `package-compatibility`: use when reviewing code, dependencies, or CI against the PHP and Laravel support matrix.
- `package-generate-skill`: use when updating the bundled Boost skill from the package implementation, README, and examples.

## Workflow

- Specs, product docs and this package's standards live in `docs/agent/`; read the matching standards before changing code.
- Done means `composer test` passes. When work must break a standard, add a row to `docs/agent/standards-feedback.md`.
- Keep this checkout on `main`: other packages build against it. Never switch branches, commit or stash here; make every change in a worktree beside the package: `git worktree add ../<Package>--<slug> -b <branch> origin/main`, removed once it is merged.
