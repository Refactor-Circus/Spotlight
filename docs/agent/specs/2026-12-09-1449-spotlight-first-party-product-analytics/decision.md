# Decision

Status: approved. Gate green; only nits left. Brief risk: high (new package).

## Nits
- PageQuery::narrow() does not escape % and _ in the LIKE prefix (results stay correct; matches() re-filters in PHP).
- GET events/{event} and show-spotlight-event-tool load the event before the permission check (404 vs 403 on unguessable uuids).
- IpHash uses the app key directly for both ip and session id HMACs, with no per-purpose label.
- Console command tests live in tests/Feature/Commands, not tests/Feature/Console.
- Spotlight::track() docblock still says Keystone's TrackedEventName (moved to Spotlight by D-024).
