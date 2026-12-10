# Spotlight: first-party product analytics package

Ticket: [#1](https://github.com/Refactor-Circus/Spotlight/issues/1)

## Goal

Give suite apps Segment-style product analytics they own. Spotlight records what signed-in users do, in the app's own database. It delivers those events through Impex to any destination: Segment, Elasticsearch (through Stretch) or a custom one. Any package, including a checkout package that doesn't exist yet, is tracked just by its events implementing Spotlight's `Trackable` (D-024).

## Acceptance criteria

Each criterion names how it is proved (see "Testing" under Design). "Test" means a Pest test run by `vendor/bin/pest`. Decisions D-011 to D-022 are in `decisions.md`.

**Package**

1. `refactor-circus/spotlight` exists at `Spotlight/` (`RefactorCircus\Spotlight`) and is registered with Keystone as package `spotlight`. It requires:
   - PHP `^8.5`
   - `laravel/framework` and `laravel/passport` at the same constraints as Keen (`^13.35`, `^13.12`)
   - `refactor-circus/keystone` `^2.1`, a tagged release and never `dev-main` (D-024)
   - `refactor-circus/impex` `^2.1` (D-015)
   - `refactor-circus/stretch` `^1.0` (D-012, D-023)

   It suggests nothing. A `ComposerTest` (as in Keen) asserts these requires and the Keystone constraint. `composer test` passes, including lint, PHPStan and an `ArchTest.php` with the shared preset.
2. `config/spotlight.php` has a banner per section:
   - `enabled`
   - `tables`
   - `policies`
   - `queue`: connection, queue name, `sync`
   - `events`: the map
   - `ignore`
   - `redact`
   - `limits`: `max_bytes`, default 65536 (D-018)
   - `client`: the `events` allowlist, `guards` (default `['api']`, D-021), `max_properties`, `max_depth`, `max_bytes`, and the rate limit
   - `context`: `hash_ip`, default false
   - `retention_days`: default 365; `null` keeps forever
   - `delivery`:
     - `settle_seconds`: default 30
     - `max_per_run`: default 50000
     - `tries`: attempts per page, default 5
    - `body_policy`: the Impex body policy for Spotlight's channels, default `failures`
   - `destinations`: name => an entry with:
     - `driver`
     - `events` filter
     - `schedule`: cron, default every minute
     - `batch_size`
     - driver keys such as `write_key`, `user_key`, `regulations_token`, `workspace`, `index`, `connection`, `channel`
   - `routes`: prefix, and middleware defaulting to `['api', 'auth:api']`
   - `mcp`

   Fresh-install defaults deliver to no destination and accept no client events. A test loads the published config and asserts `destinations === []` and `client.events === []`. `DocsTest` asserts that every top-level key has a banner comment and a README mention.

**Capture**

3. Dispatching any event that implements `RefactorCircus\Spotlight\Contracts\Trackable`, while `trackUser()` resolves a user, stores exactly one `TrackedEventModel`. It has:
   - `event` = `trackAs()`
   - `properties` = the redacted `trackProperties()`
   - the user's morph type and key
   - `occurred_at`

   Test at the action/listener layer with a fixture event and `queue.sync` true.
4. Dispatching any event class named in `spotlight.events` stores a tracked event, even though the class doesn't implement `Trackable` (D-020: any event class, not only Keystone action events).
   - A map entry is either `Class => 'Name'` or `Class => ['as' => 'Name', 'properties' => invokable class or [Class::class, 'method']]`.
   - Closures are not supported in the map, because they break `config:cache`.
   - The user is the event's `user` property if it has one, otherwise the authenticated user.

   Tested with a local fixture shaped like Polycart's `CartCreatedActionEvent`. Polycart is not a dependency.
5. An event with no resolvable user stores nothing and dispatches no job (`Queue::assertNothingPushed()`, zero rows). `Spotlight::track()` with no user returns `null` for the same reason.
6. Each of these stores nothing, with one test per case:
   - events listed in `spotlight.ignore`
   - Spotlight's own events
   - every event while `spotlight.enabled` is false
7. Spotlight registers listeners only for `Trackable` and the mapped classes, and never `Event::listen('*')`. A wiring test asserts that after boot:
   - `Event::getRawListeners()` has no `'*'` key and no wildcard key
   - it contains `Trackable::class` and every mapped class
   - dispatching an unrelated event invokes no Spotlight code (the listener spy count is zero)
8. Each stored event's `context` holds these keys:
   - `surface`: Keystone `Surface::current()`
   - `correlation_id`
   - `session_id`: present only when a session exists
   - `user_agent`
   - `ip`: present only when `context.hash_ip` is true, as an HMAC keyed by the app key; never the raw ip (D-014)
   - `package`: the Keystone package that owns the event class; absent when none does
   - `source_event`: the class

   One test per key, including that `ip` is absent by default and the stored value never equals the raw ip.
9. The `spotlight.correlate` middleware sets one correlation id per request and echoes it in the response's `X-Correlation-Id` header (D-013).
   - It keeps an incoming `X-Correlation-Id` that is a valid uuid, and replaces any other value.
   - Every event tracked in that request shares the id, and a second request gets a different one.
   - The middleware is applied in Spotlight's own route group. `DocsTest` asserts the README section on adding it to the host's `web`/`api` groups.
10. Redaction drops, at any depth, keys that match password, token, secret, code, cvv, cvc, card_number, pan, iban, credential, authorization, api_key, private_key or ssn, or any key in `spotlight.redact`.
    - Matching is case-insensitive on the key split into words (snake, kebab and camel case). So `access_token` and `discountCode` are dropped, but `company` and `expand` are not.
    - The short words `pan`, `code`, `cvv`, `cvc` and `ssn` match whole words only. The longer ones match as substrings.
    - Values that are neither scalars nor arrays become `get_debug_type()` of the value.
    - Redaction runs on every path into storage: `Trackable` properties, mapped-event properties, `Spotlight::track()` and `POST /track`. One test per path asserts a secret never reaches the stored row.

    Unit-tested with a dataset, including the `company`/`expand`/`postcode` false positives and depth beyond `max_depth` (deeper levels are dropped, not stored).
11. Capture never breaks the host. `EventCapture` catches any `Throwable` from `trackAs()`, `trackProperties()`, `trackUser()`, a mapped properties resolver, redaction or the job dispatch. It reports the exception (`report()`) and stores nothing, so the originating request or action is unaffected.

    Tested with `Exceptions::fake()` in three cases: a fixture event whose `trackProperties()` throws, a resolver that throws, and a faked bus whose dispatch throws. Each time, the dispatching code returns normally, the exception is reported once, and there are zero rows.
12. A re-entrancy guard stops capture while Spotlight is recording or delivering, so a custom transport or formatter that calls `Spotlight::track()` or dispatches a `Trackable` event cannot loop. The flag is reset in a `finally`, so a throwing destination does not leave capture disabled.

    Tested with a `Spotlight::extend()` formatter that dispatches a `Trackable` event: exactly one tracked event exists, and capture works again afterwards, including after the formatter threw.
13. Capture happens before the queue, so request context is captured on the request. The uuid and `occurred_at` are assigned at capture.

    The capture path itself does no database or network work when `queue.sync` is false. A test with `Queue::fake()` and `DB::listen()` asserts zero queries between dispatching the event and the job being pushed. The authenticated test user is set with `Passport::actingAs()`, so no token lookup is involved.
14. With `queue.sync` false (the default), the write happens in a queued `RecordTrackedEventJob` on the configured connection and queue (`Queue::assertPushedOn()` with both). With `queue.sync` true, it runs inline and nothing is pushed.
    - **After commit.** `RecordTrackedEventJob` is dispatched after any open transaction commits, so work that rolls back is never tracked. Test, outside a wrapping `RefreshDatabase` transaction:
      - open a transaction, dispatch, and assert `Queue::assertNothingPushed()`
      - roll back and assert nothing is pushed
      - repeat, commit instead, and assert the job is pushed
    - **Retries.** The job has `tries` and `backoff` (asserted by reading its properties) and a `failed()` hook that reports the exception (the test calls `failed()` directly).
    - **Payload.** The job serialises only the already-redacted `RecordTrackedEventData`. A test serialises the job and asserts that no model or raw event class appears in the payload.
15. A retried `RecordTrackedEventJob` never stores a second row, because the insert is idempotent on the unique `uuid`. Test: run the job twice with the same data and assert one row.
16. Server-side properties over `limits.max_bytes` (JSON-encoded, after redaction) drop the event and report it. It is not truncated. Tested on the `Trackable`, mapped and `Spotlight::track()` paths (D-018).
17. Keen auditing (D-019). The record and track action events implement Keystone's `UnauditedActionEvent`. (Delivery has no Keystone action: the page send is an Impex action.) The administrative actions (forget, replay, prune) do not, so Keen audits them. Asserted by a test listing every Spotlight `*ActionEvent` class and its expected interface.

**Storage and delivery (through Impex, D-015)**

18. `spotlight_tracked_events` has a bigint auto-increment `id` (internal: never in a resource, and used only as the delivery cursor) and a unique `uuid`.
    - The uuid is exposed as `id` in resources and sent as Segment's `messageId` and as the Elasticsearch document `_id`.
    - The resource test asserts the uuid is exposed and the bigint is not.
19. Each `spotlight.destinations` entry becomes an Impex outbound channel named `spotlight.{name}`.
    - Its transport is the Spotlight transport registered with Impex for the entry's `driver`.
    - Its `body_policy` comes from `delivery.body_policy`.
    - Secret driver keys (`write_key`, `regulations_token`) go in the channel's `credentials`. The rest (`index`, `connection`, `workspace`, `channel`, `user_key`) go in `options`. Impex's `describe()`, API and MCP show `options`, so a secret there would leak.
    - Spotlight merges the channels into `impex.channels` while booting, so `config:cache` works. A channel of that name already in `impex.channels` is left alone. A channel of the same name stored in Impex at runtime wins, per Impex's rules.

    Tests: each configured destination resolves as an Impex channel with the right transport. A stored Impex channel of the same name overrides it. `describe()` of a channel never contains the `write_key`.
20. Spotlight registers an Impex flow, `spotlight-deliver`, with `handle(string $destination, ?array $window = null)`. `$window` is null for a live run and the replay filter for a replay. Each run for one destination works as follows:
    - **Scheduling.** Impex's `impex.schedule` is keyed by flow slug and passes no arguments, so it cannot run one slug per destination. Spotlight does not use it. Instead, when the console `Schedule` resolves, Spotlight adds one entry per destination on its `schedule`. Each entry calls `Impex::run('spotlight-deliver', [$name], RunTrigger::Schedule, idempotencyKey: …)`. A flow paused in Impex (`DisabledFlowException`) is skipped quietly.
    - **Window.** A recorded action step claims the window `(cursor, upper]`, so a replayed `handle()` never recomputes it. `upper` is the highest `id` among rows created at least `delivery.settle_seconds` ago, capped at `cursor + delivery.max_per_run`.
    - **Pages.** The flow runs `batch(TrackedEventPageSource::class, …)->using(SendTrackedEventPageAction::class)->chunk(…)->tries(delivery.tries)->allowFailures(0)`. Each batch item is one page: the payload holds only the id bounds and the run id, never event data, so Impex's batch tables hold no copy of the events. The source scans the window in id order, applies the `events` filter, and emits one item of up to `batch_size` matching events. Its item key is `{name}:{fromId}-{toId}`, so a re-seeded chunk adds no duplicates.
    - **Sends.** The page action loads the rows by id bounds and filter, formats them, and calls `Impex::send('spotlight.{name}', $message)`. The message's `links` carry the run id. A failed receipt throws, so Impex retries the item up to `delivery.tries`. Impex's `batch()` defaults to one attempt, so `tries()` is required.
    - **Cursor.** A final recorded action stores `upper` in `spotlight_destination_cursors`, only if it is greater than the stored position, and only when the batch completed. A failed run leaves the cursor, so the next run retries the same window (safe, because destinations are idempotent on the uuid). Replay runs never touch the cursor.
    - **One run at a time.** `Impex::run()` returns the existing run for the same flow and idempotency key whatever its status, so a key built from the cursor would stall: a failed run, or an empty completed window, would block every later start. The key is therefore `spotlight.{name}:{Y-m-d\TH:i}` (the minute slot), which only collapses a schedule fired twice in the same minute (several servers). Overlap is prevented by the scheduled entry: it starts nothing while the destination's `last_run_id` run is not finished (a stuck run is ended by Impex's run deadline). The entry stores the new run id in `last_run_id`.

    Tested with `Impex::run()` on the `sync` queue connection (as Impex's own `BatchTest` does), asserting with `Testing\Flows` (`assertCompleted`, `assertFailed`, `travelTo`):
    - a completed run advances the cursor
    - a failing page leaves the cursor, and the next minute's run delivers it
    - an empty completed window does not block the next run
    - events newer than the settle window are left for the next run
    - two starts in the same minute yield one run; a start while the previous run is unfinished yields none
    - the schedule has one entry per destination, with each destination's own cron
    - no batch item payload contains event properties
21. The `events` filter supports `*`, exact names and `Prefix*`. Events that don't match are skipped, and the cursor still moves past them. A table-driven test covers all three forms plus a non-match.
22. Every page sent is recorded in Impex's ledger on the channel `spotlight.{name}`, linked to the run through the message's `links`. Impex's transports record their own sends (`MessageRecorder`, as `FileTransport` does), so each Spotlight transport records too. That includes the Elasticsearch transport, which makes a Stretch call rather than an HTTP request. A test asserts one ledger message per page, successful or failed. The `write_key`, basic-auth credentials and URL userinfo never appear in a ledger row or a reported exception: a test configures a distinctive secret and asserts it appears nowhere.
23. The `segment` transport POSTs to Segment's `/v1/batch`.
    - **Auth.** Basic auth from `write_key`.
    - **Event payload.** `messageId` (the uuid), `userId` (from the configured `user_key`, default the model key), `event`, `properties`, `context` and an ISO-8601 `timestamp`.
    - **Size limits.** Pages are split to stay under 500 KB per request. An event over 32 KB is skipped and reported, without failing its page.
    - **Errors.** Any non-2xx response returns a failed receipt with its status code, so the page action throws and Impex retries up to `delivery.tries`. A permanent 4xx is simply retried to exhaustion, then fails the item and the run visibly. Impex has no non-retryable item failure.

    Tested with `Http::fake()`, `Http::fakeSequence()` and `Http::assertSent()`, with `Http::preventStrayRequests()` on.
24. The `elasticsearch` transport sends each page as one Stretch `ClientContract::bulk()` call: index operations into the configured index, with `_id` set to the uuid, so re-sends are idempotent. Tested by binding a fake `ClientContract` and asserting the bulk body. No real Elasticsearch.
25. The `log` transport writes the payload to a configured log channel. Tested with an array log handler.
26. Custom destinations: `Spotlight::extend('name', FormatterClass::class)` registers a formatter (the `Destination` contract turns a page of events into an Impex `OutboundMessage`). It pairs with a transport registered with `Impex::transports()->extend()`. When a destination is resolved by its flow run, the replay command or the forget command, an unknown driver throws `UnknownDestinationException` naming the destination. It never throws while the provider boots or while recording. Tests:
    - booting with a bad driver throws nothing
    - recording still works with one good and one bad destination, and the good destination's run delivers
    - `spotlight:replay` on the bad destination fails before starting a run
27. `GET {prefix}/destinations` returns one `DestinationResource` per destination:
    - name, driver and `events` filter
    - `cursor`
    - `behind`: the highest settled `id` minus the cursor
    - the last Impex run's id, status and finished time

    It never includes destination config values: a test compares the resource's keys to an exact list.

**Commands**

28. `spotlight:replay {destination} {--since=} {--until=} {--event=} {--user=}` starts a `spotlight-deliver` run in replay mode over the filtered window, without moving the live cursor.
    - It prints the Impex run id (asserted with `expectsOutputToContain`).
    - It refuses an unknown destination before starting a run.
    - Its `TrackedEventPageSource` reads in bounded chunks: a test with a `batch_size` of 2 over 5 events, under `DB::listen()`, asserts several `limit` selects and never an unbounded select.
29. `spotlight:prune` deletes tracked events older than `retention_days`, and does nothing when that is `null`.
    - The model is `MassPrunable`, and the command takes the same path as `model:prune` (`pruneAll()` in chunks of the default 1000).
    - A test with more rows than one chunk, under `DB::listen()`, asserts several `delete` statements, each filtered on the indexed `occurred_at`.
    - Events not yet delivered are pruned too, because retention wins. `DocsTest` asserts the README says so.
    - `Artisan::call('model:prune', ['--model' => TrackedEventModel::class])` gives the same result.
30. `spotlight:forget {user} {--type=}` runs `ForgetUserAction` (D-017):
    - It deletes all of that user's tracked events, in chunks.
    - For each destination whose transport implements Spotlight's `ForgetsUsers` contract, it asks the destination to forget the user, through Impex so the call is in the ledger:
      - Elasticsearch: Stretch `deleteByQuery` on `userId`.
      - Segment: the Public API's regulations endpoint (`SUPPRESS_WITH_DELETE`), only when `regulations_token` and `workspace` are configured.
    - Destinations that can't forget are listed in the output as "not supported".
    - The action is audited by Keen (criterion 17).

    Tests: rows deleted, the Stretch fake receives the query, the Segment regulations request is sent with `Http::fake()`, and the output names unsupported destinations.

**HTTP and MCP**

31. `POST {prefix}/track` with `{event, properties, message_id?}` records the event for the user authenticated by one of the `client.guards` (D-021). It returns 202 with the tracked event's id.
    - **Auth.** Guests get 401.
    - **Allowlist.** An event not on `client.events` gets 422 on `event`.
    - **Size.** Properties over the count or depth limits get 422 on `properties`. A request body over `client.max_bytes` gets 413 before validation runs.
    - **Rate limit.** Requests are rate-limited per user. With the limit set to 2 in the test:
      - the third request in the window returns 429 with `Retry-After`
      - a different user is not limited
      - the window resets after `Carbon::setTestNow()` moves past it
    - **Duplicates (D-016).** An optional `message_id` uuid becomes the event's uuid.
      - A repeat from the same user returns 202 with the same id and stores nothing new.
      - The same `message_id` from a different user gets 422 on `message_id`.
      - A `message_id` that isn't a uuid gets 422.
    - **Ignored fields.** `occurred_at`, `user_id`, `context` and `id` from the client are ignored: the stored row has `occurred_at` of now, the authenticated user, server-built context and the server's or `message_id`'s uuid.
    - **Source.** Client events are stored with `context.source = 'client'`. `DocsTest` asserts the README explains that this field is how to tell them apart from server events with the same name.

    A test asserts that the route's auth middleware follows `client.guards`.
32. These reads are authorized by policies through Keystone authorization:
    - `GET {prefix}/events`: filter by `user`, `event`, `from` and `to`. Always cursor-paginated, `per_page` capped at 100, and `to` before `from` gets 422 on `to`.
    - `GET {prefix}/events/{event}`: returns one `TrackedEventResource`.
    - `GET {prefix}/destinations`: criterion 27.

    `POST {prefix}/users/forget` (`{user_type, user_id}`) runs `ForgetUserAction`.

    The permissions are `spotlight.events.view`, `spotlight.destinations.view` and `spotlight.users.forget`. Each route is tested for 401, 403 and success. Stored properties may hold PII, so no permission is granted to any role by default (a test asserts no seeded role carries one). The `user` filter is no way around this: a user without permission gets 403 even when filtering for their own events.
33. These MCP tools return the same payloads and errors as their HTTP routes, with the same authorization (D-011):
    - `list-spotlight-events-tool`
    - `show-spotlight-event-tool`
    - `list-spotlight-destinations-tool`
    - `track-spotlight-event-tool`, with the same allowlist and limits as `/track`
    - `forget-spotlight-user-tool`

    A test calls each tool and the matching route, and asserts equal `data` for the same fixture and the same error field for a rejected input.
34. `openapi.json` is committed and current. A test (`OpenApiTest`, as in Keen) regenerates the document in memory and fails when it differs from the committed file. It also asserts that every route in criteria 31 and 32 appears in it.
35. The generated `@refactor-circus/spotlight-client` is committed and current.
    - Besides the generated API, it exports `track(event, properties?, messageId?)` and a Nuxt `useTracking()` composable that calls `POST /track` and sends a generated `message_id`.
    - **In Pest.** `vendor/bin/pest` can't run npm. Like the Headless `composer client` test, it asserts that the generated client files match a fresh generation from `openapi.json`, and that the entry file exports `track` and `useTracking`.
    - **In Vitest (D-022).** The client package has Vitest tests, run with a mocked `fetch`, covering:
      - `track()` posts the right body
      - `useTracking()` reuses one `message_id` across a retry
      - errors don't throw into the caller

      `npm test`, `npm run typecheck` and `npm run build` run as a separate CI step, documented in the README and run by the factory's verify step.

**Public API and docs**

36. The `Spotlight` facade exposes:
    - `track(string|BackedEnum $event, array $properties = [], ?Authenticatable $user = null): ?TrackedEventModel`
    - `extend()`
    - `destinations()`
    - `forget()`
    - `fake()`

    A reflection test asserts its `@method` docblock matches the implementation's signatures. A `BackedEnum` name is stored as its value.
37. Under `Spotlight::fake()`, nothing is stored, sent or started: zero rows, `Queue::assertNothingPushed()`, no Impex run, no HTTP. This holds for the facade's `track()` and for `Trackable` and mapped events.
    - The fake still runs the same user resolution, redaction, size limit and destination `events` filters against config, and records `(destination, name)` pairs.
    - That makes these assertions work: `assertTracked($name, ?callable)` (the callable receives the name, redacted properties and user), `assertNotTracked`, `assertNothingTracked` and `assertSentTo($destination, $name)`.
    - Each assertion has a passing test and a failing one (`expectException`).
38. The README documents:
    - install, including Impex's scheduler and sweep (`impex:tick`), without which deliveries never run
    - signed-in-only tracking
    - opting in with `Trackable` / `TracksEvent`, with a checkout example using `TrackedEventName::OrderCompleted`
    - the config events map, with Polycart examples
    - destinations as Impex channels, and custom formatters and transports
    - replay, prune and forget
    - the client helper
    - privacy: redaction, key-based-only redaction, ip hashing, retention, forget and the size limit

    A `DocsTest` (as in Keen) asserts a heading or phrase for each, and that README code samples for `Trackable` and `Spotlight::track()` reference classes that exist.
39. A Boost skill is generated under `resources/boost/skills`. A test asserts the file exists, names the facade methods and the config keys, and is current against the generator.

## Design

**Tracking contract** (D-024: in Spotlight, moved from the closed Keystone spec `trackable-events`). Spotlight ships:
- `Contracts\Trackable`: `trackAs(): string`, `trackProperties(): array`, `trackUser(): ?Authenticatable`.
- `Concerns\TracksEvent`:
  - the name comes from the class basename without `ActionEvent`/`Event`, as a headline
  - properties default to empty
  - the user comes from an `actor` or `user` property, otherwise `auth()->user()`
- The `TrackedEventName` string enum of Segment e-commerce v2 names.

Spotlight builds against tagged Keystone `^2.1`. Packages that tag their events require Spotlight. It requires Impex (delivery, D-015) and Stretch (Elasticsearch, D-012). It doesn't require Guardian or Keen: the redaction and ip-hash helpers are small enough to own, and Spotlight must not pull SSO in.

**Domains.**
- **`Domains/TrackedEvent`:**
  - `TrackedEventModel`: bigint `id`, `uuid`, `user` morphTo, `properties`/`context` array casts, `MassPrunable`.
  - `TrackedEventPolicy`.
  - Actions:
    - `RecordTrackedEventAction`, with `RecordTrackedEventData`: uuid, event, properties, userType, userKey, context, occurredAt.
    - `TrackEventAction`, the client path, with `TrackEventData`.
    - `ListTrackedEventsAction` and `ShowTrackedEventAction`.
    - `PruneTrackedEventsAction`.
    - `ForgetUserAction`, with `ForgetUserData`.
  - Their event pairs.
  - `Services/EventCapture`: the listener.
  - `Support/Redactor` and `Support/IpHash`.
  - `Http`: requests and controllers.
  - `Resources/TrackedEventResource`.
  - MCP tools.
  - `routes.php`.
- **`Domains/Destination`:**
  - `DestinationCursorModel`, on the `spotlight_destination_cursors` table.
  - `DestinationPolicy`.
  - `Contracts/Destination`, the formatter: `format(Collection $events): OutboundMessage` and `limits()`.
  - `Contracts/ForgetsUsers`.
  - `Services/DestinationRegistry`: a singleton that resolves destinations from config, `extend()`, and merges Impex channels at boot.
  - `Flows/DeliverFlow`, an Impex `Flow`.
  - `Batch/TrackedEventPageSource`, an Impex `BatchSource`.
  - `Actions/SendTrackedEventPageAction`, `ClaimWindowAction` and `AdvanceCursorAction` (Impex actions).
  - `Services/DeliverySchedule`: the per-destination console `Schedule` entries and the overlap check.
  - `ReplayDestinationAction`, with `ReplayDestinationData`.
  - `ListDestinationsAction`.
  - The transports `SegmentTransport`, `ElasticsearchTransport` and `LogTransport`, which implement Impex `Transport`. The Segment and Elasticsearch transports also implement `ForgetsUsers`.
  - The formatters `SegmentFormatter`, `ElasticsearchFormatter` and `LogFormatter`.
  - `Resources/DestinationResource`.
  - `Console/ReplayCommand`.
- **Top level:**
  - the `Spotlight` entry point and facade, and `SpotlightFake`
  - `Http/Middleware/CorrelateRequest`
  - `Console/PruneCommand` and `Console/ForgetCommand`
  - `SpotlightException` and `UnknownDestinationException`

**Flow.**
1. An event is dispatched.
2. The `EventCapture` listener runs synchronously and does no DB work. It resolves the name, user and properties, applies redaction and the size limit, builds the context, and assigns the uuid and `occurred_at`.
3. `RecordTrackedEventAction` inserts the row, inline or through `RecordTrackedEventJob`, dispatched after commit.
4. On each destination's schedule, Spotlight starts an Impex `spotlight-deliver` run, which reads `(cursor, upper]` page by page through `batch()`.
5. Each page goes to `Impex::send('spotlight.{name}')`, then the destination's transport, and is recorded in Impex's ledger.
6. When the run completes, the cursor advances.

**Loop guard.** `EventCapture` skips any class under `RefactorCircus\Spotlight\`. A re-entrancy flag also stops it during recording and delivery. Spotlight's action events don't implement `Trackable`.

**Tables.**
- `spotlight_tracked_events`:
  - columns: bigint `id` pk, `uuid` unique, `user_type`, `user_id` string(191), `event` string(191), `properties` json, `context` json, `occurred_at`, `created_at`
  - indexes: (`user_type`,`user_id`,`occurred_at`), (`event`,`occurred_at`), `occurred_at`, `created_at`
- `spotlight_destination_cursors`: `destination` string pk, `position` bigint, `last_run_id` nullable, timestamps.

**Testing.** Follows `testing/test-layers`: behaviour is tested at the actions, `EventCapture` and the flow, while HTTP, MCP and commands test wiring only.
- **Environment.** Orchestra Testbench with in-memory sqlite, plus the package migrations and Impex's. `queue.sync` is true in the base `TestCase` and set to false only in the criteria that assert queueing (13, 14). Criterion 14's after-commit test must not run inside a wrapping `RefreshDatabase` transaction.
- **Flows.** Impex flows are started with `Impex::run()` on the `sync` queue connection, as Impex's own `BatchTest` does (`Testing\Flows::run()` drives steps inline and is not shown to drain batch items). They are asserted with `RefactorCircus\Impex\Testing\Flows` (`assertCompleted`, `assertFailed`, `travelTo`).
- **No real services.** No test reaches a real Segment or Elasticsearch. The base `TestCase` sets `Http::fake()` and `Http::preventStrayRequests()`, and binds a recording fake of Stretch's `ClientContract`.
- **Fixtures.** Local `Trackable` events, a Polycart-shaped mapped event, and a throwing event, resolver and formatter, all under `tests/Fixtures`. Time-dependent criteria (rate limit, retention, settle window, `occurred_at`) use `Carbon::setTestNow()`. Reported exceptions are asserted with `Exceptions::fake()`.
- **Auth.** Passport is exercised with `Passport::actingAs()`, and policies with Keystone's authorization test helpers, as in Keen.
- **Static checks.** `ArchTest`, `ComposerTest`, `DocsTest` and `OpenApiTest` mirror Keen's. Vitest covers the client outside Pest (criterion 35).

**Departures from standards.**
- `models/stored-identifiers` prefers slugs. Tracked events have no natural slug, so the uuid is the public identifier. To be recorded in `docs/agent/standards-feedback.md`.
- Impex batch actions are Impex actions (a public `execute()` resolved by Impex), not Keystone actions with event pairs. `SendTrackedEventPageAction` is that kind. Spotlight's Keystone actions keep their event pairs (criterion 17).

## Out of scope

- Anonymous tracking and identity stitching.
- Segment `identify`, `page`, `group` and `alias` calls.
- Checkout.
- Dashboards, funnels or an Atrium module.
- Inbound webhooks from destinations.
- Consent or opt-out management.
- Client-side batching or offline queues.
- Real-time (sub-minute) delivery.
- Tagging other packages' events with `Trackable` (each package's own spec, requiring Spotlight).
- Changes to Polycart (including making its events `Trackable`), Keen, Impex, Stretch or Headless.

## Risks and open questions

- **Volume.** Each event is one row. Delivery adds one Impex batch item and one ledger message per page, not per event. A later spec may add partitioning or an aggregate table.
- **Late commits.** Ids are allocated at insert, but concurrent transactions can commit out of id order. The settle window (`delivery.settle_seconds`) keeps the cursor from passing an id that hasn't committed yet. A record transaction held longer than the window could still be skipped. Record transactions are a single insert, so 30s is a wide margin. The README documents this and the knob.
- **Latency.** Delivery runs on a schedule, at most once a minute by default, so destinations see events up to about one minute plus the settle window late.
- **Hot path.** The listener does no database or network work. Reading `auth()->user()` may resolve a Passport token that the request already resolved. A queue outage with `queue.sync` false surfaces only as a reported exception (criterion 11), never as a failed request.
- **Hashed ip.** The hash is an HMAC keyed by the app key, so rotating `APP_KEY` changes every later hash (documented). An unkeyed hash of an ip can be reversed by brute force and must not be used.
- **PII.** Properties are free-form. Redaction is key-based only, so values such as emails in free text aren't caught. The README must say so. Impex ledger bodies follow `delivery.body_policy`, default `failures`, so successful payloads aren't kept a second time.
- **Copies in Impex.** Batch items hold id bounds only, so they carry no event data. The ledger keeps failed bodies under the default `failures` policy, and those bodies may hold PII. Neither `spotlight:forget` nor `spotlight:prune` edits the ledger. The README says so and points at Impex's own ledger retention.
- **Forget at destinations.** Segment deletion needs a Public API token and workspace, separate from the write key. Without them, forget is local plus Elasticsearch only, and says so.

## Addendum 2026-12-09 (D-024)

`Contracts\Trackable`, `Concerns\TracksEvent` and `Enums\TrackedEventName` live in Spotlight (`RefactorCircus\Spotlight\...`), with their unit and feature tests from the closed Keystone spec `trackable-events`. Spotlight requires Keystone `^2.1`. A package that tags its events requires Spotlight and turns capture off with `spotlight.enabled` when it doesn't want it.

## Addendum (2026-12-09)

- D-029: criterion 8's `session_id` is an HMAC of the session id keyed by the app key (same keying as the hashed ip), never the raw id. Rotating `APP_KEY` changes every later session hash.

## Addendum 2026-12-09: build on the v3 suite (D-031 to D-034)

39. `composer.json` requires keystone, impex and keen `^3.0` (stretch unchanged); nothing in `src/`, `tests/`, `config/`, docs or the Boost skill names `RefactorCircus\Keystone\Contracts\UnauditedActionEvent` or any other API Keystone 3 removed.
40. The base TestCase loads Keen; auditing is off where query counts matter; no runtime guards around Keen.
41. `Keen::authorizeHistory('spotlight', …)` is registered in boot() with `spotlight.audit.view`; tests cover guest 401, 403 without the ability, 200 with it, and the record/class-string subject checks through Keen's `GET {prefix}/history`.
42. Route and tool tests follow D-034; `composer test` passes against Keystone, Keen and Impex 3.
