# Decisions

(D-001 to D-010 are in shape.md.)

## D-011: Which read and write surfaces ship in v1 besides POST /track?
- Choice: Everything, including the `track-spotlight-event-tool` MCP tool (same allowlist as HTTP).
- Rationale: user chose full surface parity.
- Date: 2026-12-09
- Raised by: spec review (scope)

## D-012: How does the Elasticsearch destination talk to Elasticsearch?
- Choice: Spotlight **requires** `refactor-circus/stretch` and the Elasticsearch transport uses Stretch's `ClientContract` (`bulk()`, `deleteByQuery()`) only. No raw-HTTP fallback.
- Rationale: user first chose "Stretch, else HTTP", then allowed Spotlight to require sibling packages ("feel free to require any of the other packages you find useful"), and confirmed one Stretch-only path.
- Date: 2026-12-09
- Raised by: spec review (scope, testability)

## D-013: Where does the per-request correlation id middleware live?
- Choice: In Spotlight for now.
- Rationale: accepted recommendation; revisit if Keen or Guardian need it.
- Date: 2026-12-09
- Raised by: spec review (scope)

## D-014: Keep the opt-in hashed ip (context.hash_ip, off by default)?
- Choice: Keep it (HMAC keyed by the app key).
- Rationale: accepted recommendation.
- Date: 2026-12-09
- Raised by: spec review (scope)

## D-015: How are deliveries fanned out?
- Choice: Through **Impex**. Each destination is an Impex outbound channel (`spotlight.{name}`) with a Spotlight-registered transport (`segment`, `elasticsearch`, `log`). One scheduled Impex flow run per destination drains undelivered events with Impex `batch()` (each batch item is a page of events, one channel send per page). A per-destination cursor replaces per-event delivery rows. Impex runs and its ledger are the delivery state. Replay is the same flow over an explicit window.
- Rationale: user: "use impex, actually feel free to require any of the other packages you find useful to what you're building"; then chose the scheduled batch flow shape (scales to high volume, ~1 minute latency).
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-016: How are duplicate client /track calls handled?
- Choice: The client may send a `message_id` uuid. The server uses it as the event's uuid and dedupes per user.
- Rationale: accepted recommendation; matches Segment messageId.
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-017: What happens to a user's tracked data on deletion or erasure?
- Choice: Ship `spotlight:forget` now. It deletes the user's rows and asks each destination whose transport supports it to forget the user.
- Rationale: user chose it over documenting only.
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-018: Cap the size of properties from server-side events too?
- Choice: A global `limits.max_bytes` (default 64 KB) on every path; an event over it is dropped and reported.
- Rationale: accepted recommendation.
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-019: Should Spotlight's own action events be audited by Keen?
- Choice: Audit only administrative actions (forget, replay, prune). High-volume actions (record, track, deliver) implement Keystone's `UnauditedActionEvent`.
- Rationale: user: "audit just administrative actions (like forget)".
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-020: Which event classes may the spotlight.events config map name?
- Choice: Any event class.
- Rationale: accepted recommendation (resolves shape D-009).
- Date: 2026-12-09
- Raised by: spec review (scope)

## D-021: Which auth guards can call POST /track?
- Choice: A configurable guard list (`client.guards`), default `['api']` (Passport).
- Rationale: accepted recommendation (resolves shape D-010).
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-022: How is the TS client's track()/useTracking() behaviour tested?
- Choice: Vitest in the client package against a mocked fetch, run as a separate CI step from Pest.
- Rationale: accepted recommendation.
- Date: 2026-12-09
- Raised by: spec review (testability)

## D-023: Stretch has no release; how should Spotlight depend on it?
- Choice: Tag Stretch v1.0.0 (its first release as refactor-circus/stretch, with branch alias dev-main => 1.x-dev) and require `refactor-circus/stretch ^1.0`. Supersedes the `^2.1` in criterion 1, which was a spec error (Keystone's tags were misread as Stretch's).
- Rationale: user chose the recommended option and asked for the Stretch release to be made.
- Date: 2026-12-09
- Raised by: build (group 1 implementer)

## D-024: Where do Trackable, TracksEvent and TrackedEventName live?
- Choice: In Spotlight (`RefactorCircus\Spotlight\Contracts\Trackable`, `Concerns\TracksEvent`, `Enums\TrackedEventName`). Keystone PR #19 is closed unmerged; Spotlight requires Keystone `^2.1`. Supersedes D-002's "no package knows another" premise.
- Rationale: user's new suite direction: "packages can just require whatever packages they need from other packages and just disable the parts they don't want to use ... keystone should just be a helper package for reusable code that isn't package specific." Keystone's `UnauditedActionEvent` is moving to Keen in a later Keystone major; Spotlight adapts then.
- Date: 2026-12-09
- Raised by: user (suite direction change)

## D-025: What should Spotlight::destinations() return?
- Choice: The `DestinationRegistry` singleton: `destinations(): DestinationRegistry`, as Impex's `flows()`/`channels()` return their registries.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: build (group 5 implementer)

## D-026: What signature should Spotlight::forget() have?
- Choice: `forget(string $userType, int|string $userId): ForgottenUser`, the stored morph pair, as the command, `POST users/forget` and the MCP tool take it.
- Rationale: user chose the recommended option; it works after the user row is gone.
- Date: 2026-12-09
- Raised by: build (group 6 implementer)

## D-027: Facade methods the spec names without a signature
- Choice: The build decides them from the closest existing surface (command, route, MCP tool or action), records each as a decision here, and lists them in the PR. It does not stop to ask.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: build (group 6 implementer)

## D-028: What signature should Spotlight::fake() have? (decided by the build under D-027)
- Choice: `fake(): SpotlightFake` on the entry point, with a matching facade `@method` line, as `track()`/`extend()`/`destinations()`/`forget()` are (architecture/public-api). Each call binds a fresh `RefactorCircus\Spotlight\Testing\SpotlightFake` in the container and returns it; assertions are called on the returned fake (`$fake->assertTracked(...)`), not statically on the facade. `EventCapture` hands each ready event to the bound fake instead of writing it, so resolution, redaction, the size limit and destination filters run as for real. The fake also offers `tracked()` and `sent()`.
- Rationale: closest existing surface is the entry point and its facade docblock, which criterion 36's reflection test checks; Laravel's static `Facade::fake()` + root swap would need the fake to stand in for the final `Spotlight` class.
- Date: 2026-12-09
- Raised by: build (group 9 implementer)

## D-030: Should custom-driver secret keys be kept out of Impex channel options?
- Choice: Yes. Add `spotlight.delivery.secret_keys` (list of extra destination keys routed to the Impex channel's `credentials`, merged with the built-in `write_key` and `regulations_token`), and let `Spotlight::extend()` take an optional list of the driver's secret keys too.
- Rationale: user chose the recommended option; a custom driver's `api_key` must never appear in Impex `describe()`, the API or MCP.
- Date: 2026-12-09
- Raised by: review round 1 (security)

## D-029: Should context.session_id store the raw session id or an HMAC of it?
- Choice: An HMAC of the session id keyed by the app key, as the ip is hashed. The raw session id is never stored, sent to a destination or shown.
- Rationale: user chose the recommended option; a raw session id is credential-adjacent and would be copied into Segment and Elasticsearch.
- Date: 2026-12-09
- Raised by: review round 1 (security)

## D-031: Move Spotlight onto the v3 suite before release?
- Choice: Yes. Require `refactor-circus/keystone ^3.0`, `refactor-circus/impex ^3.0` and `refactor-circus/keen ^3.0`; the `UnauditedActionEvent` imports move from `RefactorCircus\Keystone\Contracts` to `RefactorCircus\Keen\Audit\Contracts` (Keen v3's namespace; check Keen's UPGRADE.md for the exact name). Follow Keystone's UPGRADE.md for anything else that applies.
- Rationale: user: "get all packages up to v3"; Keystone 3 no longer has the audit contracts.
- Date: 2026-12-09
- Raised by: suite v3 migration

## D-032: How do Spotlight's tests run with Keen required?
- Choice: The base TestCase loads Keen's provider (and migrations); auditing is off where query counts matter. No runtime guards (`app->bound()`, NullAuditTrail).
- Rationale: suite rule decided by the user for every v3 migration.
- Date: 2026-12-09
- Raised by: suite v3 migration

## D-033: Who may read Spotlight's history, which Keen now serves at `spotlight.history.index`?
- Choice: Spotlight registers its own rule with `Keen::authorizeHistory('spotlight', …)` in boot(): guests refused; whole history needs `spotlight.audit.view` (defined like Spotlight's other abilities); one record's history needs its `view` policy, a class-string `viewAny`.
- Rationale: user: "every package should have its own permissions".
- Date: 2026-12-09
- Raised by: suite v3 migration

## D-034: Route tests and declared-tool counts under Keen
- Choice: Tests decide a route is Spotlight's by its controller namespace (`RefactorCircus\Spotlight\`), never by the `spotlight.` name prefix; no hard-coded counts of `SpotlightServer::TOOLS` that only guard emptiness.
- Rationale: suite rule (Atrium D-004, Impex D-003): Keen hooks `{key}.history.index` and its tool into every package.
- Date: 2026-12-09
- Raised by: suite v3 migration

## D-035: Which version does Spotlight's first release carry?
- Choice: v3.0.0, versioned with the v3 suite: branch alias `3.0.x-dev`, MCP server, OpenAPI `info.version` and client package `3.0.0`, CHANGELOG "To be released as v3.0.0".
- Rationale: user: "make spotlight 3.0".
- Date: 2026-12-09
- Raised by: user
