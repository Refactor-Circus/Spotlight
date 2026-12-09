# Spotlight — References

| Reference | Location | Relevance | Pattern to borrow |
| --- | --- | --- | --- |
| Keen audit recorder | `Keen/src/Domains/Audit/AuditServiceProvider.php` (listens on `ActionStartingEvent`/`ActionFinishedEvent`), `Keen/src/Domains/Audit/Services/AuditRecorder.php` | Hooking into every suite action without any package depending on Keen | Listen on Keystone interfaces; derive a human name from the event class (`name()`); fill actor, surface, ip, user agent (`context()`); ignore list from config (`ignores()`) |
| Keystone action contracts | `Keystone/src/Contracts/ActionFinishedEvent.php` | Finished events fire after commit (`ShouldDispatchAfterCommit`) | `Trackable` sits beside these contracts; Keystone spec adds it |
| Keystone `Surface` | `Keystone/src/Support/Surface.php` | Which surface (http, mcp, atrium, cortex, cli, code) caused an event | `current()`, `actor()`, `request()` for event context |
| Guardian secret redaction | `Guardian/src/Domains/SecurityEvent/Support/SecretlessContext.php` | Removing secrets from properties at any depth, reducing non-scalars to their type | Same recursive drop, extended with commerce keys (card, cvv, iban) and the configured list |
| Guardian identifier hashing | `Guardian/src/Domains/SecurityEvent/Support/IdentifierHash.php` | Optional hashed ip | Keyed hash with the app key |
| Guardian package spec | `docs/agent/specs/2026-10-29-2038-guardian-package/` | The previous new-package spec at the workspace root | `new_packages` in meta.yml; factory scaffolds with `ringside new-package`; addendum "no package knows another" |
| Polycart cart action events | `Polycart/src/Domains/Cart/Events/*ActionEvent.php` | Today's funnel steps (cart created, converted, merged, transitioned) | Targets for the `spotlight.events` config map in docs and tests (test fixtures only; no Polycart dependency) |
| Stretch | `Stretch/` (`refactor-circus/stretch`) | Elasticsearch client for the ES destination | Suggested only; check whether it exposes indexing or only query building, and fall back to Laravel HTTP bulk API otherwise |
| Segment Track spec | https://segment.com/docs/connections/spec/track/ and `/spec/ecommerce/v2/` | Payload shape and e-commerce event names | `messageId`, `userId`, `event`, `properties`, `context`, `timestamp`; names for `TrackedEventName` |
