# Spec review

## Pass 1 — scope

Fixes made to `spec.md`:

1. Criterion 1: Keystone constraint now names the release that ships `Trackable` (not `dev-main`); Passport noted as the sibling-package pattern (shape.md says "Keystone only", the spec is right to add Passport).
2. Criterion 2: `destinations` config shape spelled out (`driver`, `events`, `tries`, `backoff`, driver keys). Criteria 14-16 relied on keys that were never listed.
3. Criterion 5: `Spotlight::track()` returns `null` when no user resolves.
4. Criterion 11: `queue.sync` default stated (false); uuid and `occurred_at` assigned at capture so a retried record job cannot store a duplicate row.
5. Out of scope: added consent/opt-out, client batching/offline queue, the Keystone `trackable-events` work, and Polycart making its events `Trackable`.
6. Risks: replaced the "does Stretch expose indexing" question. It does (`ClientContract::index()` and `bulk()`); the remaining question is raised as a design decision.

## Pass 1 — risk

Fixes made to `spec.md`:

1. Criterion 1: pinned `laravel/framework ^13.35` and `laravel/passport ^13.12` to match Keen (compat matrix was unstated).
2. Criterion 10 (redaction): substring matching on `pan`/`code` would drop `company`, `expand`, `postcode`; now word-based for short tokens, added `api_key`, `private_key`, `ssn`, case-insensitive, and applied on every path into storage (Trackable, mapped, `Spotlight::track()`, `/track`).
3. New criterion 10a: capture catches and reports any Throwable so tracking can never break the host request; re-entrancy guard against a custom destination re-tracking.
4. Criterion 11: record job dispatched after commit (rolled-back work never tracked), delivery rows idempotent on the unique pair so a half-finished retry converges, job `tries`/`backoff`/`failed()`, payload is the redacted data object.
5. Criterion 14: delivery job idempotent (skips `delivered`), deletes itself when the row/event was pruned, retries 429/5xx honouring `Retry-After`, permanent 4xx fail at once, removed or unknown destinations fail the row instead of throwing, `failed()` hook for killed workers, `last_error` scrubbed of write keys, basic-auth and URL userinfo, `DeliveryResource` never exposes config.
6. Criterion 18: unknown driver throws on resolution (delivery/replay), never at boot or while recording; replay fails fast.
7. Criterion 19: replay streams (`lazyById`), respects destination filter, skips delivered unless `--force` (added to signature), batches by Segment limits (500 KB/request, 32 KB/event), oversize event fails its own row only.
8. Criterion 20: prune in bounded chunks via the indexed `occurred_at`; retention wins over pending/failed deliveries.
9. Criterion 21 (now 27): body size cap before validation, client sends only `event` and `properties`, client rows stamped `context.source = 'client'`.
10. Criterion 22: read permission is ungranted by default, no self-read bypass, bounded date ranges or mandatory cursor pagination.
11. Design: loop guard extended with the re-entrancy flag; `user_id` string(191) so the composite index fits.
12. Risks: added hot path, HMAC-keyed ip hash and `APP_KEY` rotation, and deleted-user (no erasure) notes.

## Pass 1 — testability

Fixes made to `spec.md`:

1. Renumbered cleanly 1-35 (no `10a`). Old 10a split into 11 (swallow and report Throwable) and 12 (re-entrancy guard, reset in `finally`). Old 11 split into 13 (capture before queue, no DB on the capture path), 14 (queue mode, after commit, job hooks), 15 (idempotent retry). Old 14 split into 18 (delivery states), 19 (retry policy), 20 (failure hardening). Old 24 split into 30 (openapi) and 31 (client). Old 25 split into 32 (facade) and 33 (fake). Old 26 split into 34 (README) and 35 (Boost skill). Risks reference updated from `10a` to criterion 11.
2. Added a "Testing" design section: Testbench with in-memory sqlite, `queue.sync` true in the base TestCase, `Http::fake()` plus `Http::preventStrayRequests()`, Stretch never loaded, local fixtures (Polycart-shaped event, throwing event/resolver/destination), `Carbon::setTestNow()`, `Exceptions::fake()`, `Passport::actingAs()`, and `ComposerTest`/`DocsTest`/`OpenApiTest`/`ArchTest` mirroring Keen.
3. Each tricky criterion now states its proof: no-wildcard (7) via `Event::getRawListeners()`; Throwable swallowing (11) via `Exceptions::fake()` and throwing fixtures; re-entrancy (12) via a destination that dispatches a `Trackable`; no-DB capture (13) via `DB::listen()`; after-commit (14) via an explicit transaction outside `RefreshDatabase`; retry idempotency (15) by running the job twice and by a half-finished retry; lazy streaming (25) and chunked prune (26) via `DB::listen()` query shapes; rate limiting (27) with a limit of 2, per-user isolation and `setTestNow`; secret scrubbing (20) with a distinctive `write_key`.
4. Vague wording removed: "documented"/"documents" criteria (9, 27, 26, 34) now assert via `DocsTest`; "cheap" replaced by the zero-query assertion; "never" claims each have a named negative test; `context.package` and `session_id` "when known/exists" now mean key absent; "debug type" is `get_debug_type()`; ip hash is an HMAC.
5. Criterion 4: closures removed from the mapped properties resolver (they break `config:cache`); invokable class or `[Class, 'method']` only.
6. Criterion 19: the retry signal is now concrete (`DeliveryFailedException` with `retryable` and `retryAfter`) so the 429/5xx/4xx branches can be tested with `Http::fakeSequence()`. Criterion 20: "worker killed" is tested by calling `failed()` directly with the max-attempts and timeout exceptions.
7. Criterion 27: status for an oversize body fixed at 413 (before validation) and 422 for count/depth; the "unknown extra key ignored" case is stated as an observable (past `occurred_at` ignored, server context, server uuid).
8. Criterion 28: the risk critic's "bounded date range or mandatory cursor pagination" was an untestable either/or. Resolved to the cheaper branch: cursor pagination always, `per_page` capped at 100, `to` before `from` is 422. No span cap.
9. Criterion 26: prune chunking is `MassPrunable::pruneAll()` (default 1000), so `spotlight:prune` and `model:prune` share one path and the "no huge DELETE" claim is checkable.
10. Criterion 29: MCP parity is checked by comparing tool output to the HTTP response for the same fixture.
11. Criterion 31: `vendor/bin/pest` cannot run npm, so it asserts the generated client is committed, matches a fresh generation, and exports `track` and `useTracking`; typecheck and build are a separate CI step.
12. Criterion 33: `assertSentTo` under a fake that sends nothing was contradictory; the fake now evaluates destination filters and records `(destination, name)` pairs.
13. Criterion 24: the "bad driver does not break recording" claim is now a test with one good and one bad destination.

## Pass 2 — recheck

Checked D-011 to D-022 against `spec.md`, and the D-015 rewrite against the real Impex and Stretch code. No stale references remain to `spotlight_deliveries`, `DeliveryModel`, `DeliverTrackedEventJob`, per-delivery rows, `--failed`/`--force`, a `suggest` Stretch, an HTTP Elasticsearch fallback, or a deliveries read endpoint or tool. D-011, D-012, D-013, D-014, D-016, D-018, D-020, D-021 and D-022 landed as written. Stretch's `ClientContract` has `bulk()` and `deleteByQuery()`, as the spec uses.

Fixes made to `spec.md`:

1. Criterion 17 still listed "deliver" among the unaudited Keystone actions. Delivery is now an Impex action with no event pair, so it names record and track only (D-019).
2. Criterion 20, scheduling. Impex's `impex.schedule` is keyed by flow slug and passes no arguments (`FlowServiceProvider` runs `impex:run-flow {slug} --trigger=schedule`), so "one flow scheduled once per destination" could not work. Spotlight now adds one console `Schedule` entry per destination that calls `Impex::run('spotlight-deliver', [$name], RunTrigger::Schedule, …)`.
3. Criterion 20, idempotency. `Impex::run()` returns the existing run for the same flow and key whatever its status. The old key `spotlight.{name}:{cursor}` would have blocked every retry after a failed run, and every run after an empty completed window (the cursor does not move). The key is now the minute slot, which only dedupes a double-fired schedule. Overlap is prevented by skipping while `last_run_id` is unfinished.
4. Criterion 20, determinism. Flow `handle()` is replayed, so the window claim and the cursor write are recorded action steps. The cursor write is monotonic. `handle()` takes `(destination, ?window)` so replay uses the same flow.
5. Criterion 20, batch semantics. Impex `batch()` defaults to one attempt per item, so `tries(delivery.tries)` is required (new `delivery.tries`, default 5, in criterion 2). A batch item action receives only its payload, so the run id travels in the payload and goes onto the message `links`. Payloads hold id bounds only, never events, so Impex's batch tables hold no PII copy. Item keys are `{name}:{from}-{to}`.
6. Criterion 19. Secrets (`write_key`, `regulations_token`) go in channel `credentials`, because Impex's `describe()`, API and MCP expose `options`. A host's own `impex.channels` entry of the same name is left alone. Tests added.
7. Criterion 22. Impex transports record their own ledger rows (`MessageRecorder`), so the Elasticsearch transport, which is not HTTP, must record too.
8. Criterion 23. Impex has no non-retryable item failure, so a permanent 4xx is retried to exhaustion, then fails. The old "fails the item at once" could not be built.
9. Design/Testing. `Testing\Flows::run()` is `runSync` and is not shown to drain batch items. Tests start runs with `Impex::run()` on the sync queue (as Impex's `BatchTest` does) and assert with the `Flows` helpers.
10. Design/Domains, Flow and Risks. Added `ClaimWindowAction`, `AdvanceCursorAction` and `DeliverySchedule`, and a risk that the Impex ledger keeps failed bodies that forget and prune do not touch.

Open design questions (not decided here) from pass 1, now closed by D-012 and D-022:

1. Elasticsearch driver with Stretch and raw HTTP paths (already raised by scope review): testability consequence added. Options: (a) drop the Stretch path, use HTTP only, one tested path; (b) keep both and add Stretch as `require-dev` with a fake `ClientContract`; (c) keep both and leave the Stretch path untested. Recommend (a).
2. Runtime test of the TS client. Options: (a) typecheck and build only; (b) add vitest as a client dev dependency to test `track()` and `useTracking()` against a mocked `fetch`; (c) assert only the committed files in pest. Recommend (b) if the factory verify step can run npm, else (a).
