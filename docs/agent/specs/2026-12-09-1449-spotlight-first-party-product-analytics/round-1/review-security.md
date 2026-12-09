VERDICT: CHANGES

Security review, round 1. No blockers. Auth on every route and MCP tool is sound (policies, no default grants, client guards, 413 and rate limit before validation, uuid-only correlation header, keyed ip hash, secrets kept in credentials and scrubbed from ledger rows). Three minor findings and one decision.

## Findings

1. minor: forget at destinations is not scoped by user type (src/Domains/Destination/Transports/ElasticsearchTransport.php forget(), SegmentTransport.php subjectIds()). The Elasticsearch deleteByQuery matches only `userId`, and the Segment regulation names only the key. Forgetting `App\Models\User` 5 also deletes the documents of any other user type with key 5 at the destination, which is data loss beyond the request. Fix: also match the userType the formatters send (EventDocument `userType`) in the ES query. For Segment, where userId carries no type, document the limit in the README and in the forget output, or skip when two user types are in use.

2. minor: ForgetUserData `user_type` is an unvalidated string that is autoloaded (src/Domains/Destination/Transports/SegmentTransport.php subjectIds(): `is_a($class, Model::class, true)` and `$class::query()->find()`). A caller with `spotlight.users.forget` can make the app autoload an arbitrary class name. Fix: resolve only through `Relation::getMorphedModel()` or classes already loaded and known as an Eloquent model (`class_exists($class, false)`), else fall back to the stored key.

3. minor: a concurrent `message_id` collision can return another user's event (src/Domains/TrackedEvent/Actions/RecordTrackedEventAction.php, TrackEventAction.php). TrackEventAction checks ownership only before the insert. With `queue.sync` true, `insertOrIgnore()` followed by a read by uuid returns whichever row won the race, so user B can get user A's event, properties and context in the 202 body. The uuid must be guessed or leaked, so the window is narrow. Fix: in TrackEventAction re-run `sentBy()` on the event `capture->client()` returns, and throw the same `message_id` ValidationException when it is not the caller's.

4. nit: src/Domains/Destination/Support/PageQuery.php `narrow()` builds `LIKE $prefix.'%'` without escaping `%` and `_`. `matches()` re-filters in PHP, so results are right and only the query is wider. Escape the prefix.

## Checked, no issue

- Routes: /track uses client.guards, the rest use the group's auth plus policies. The events `user` filter is no way around the permission. Invalid route auth config is stricter, not looser.
- Redactor and the size limit run on every path before storage. The server-built context cannot be set by a client.
- MCP requests mirror HTTP authorization, rate limit and size checks.
- DestinationResource exposes no config values. Segment write key and regulations token are scrubbed from errors, the endpoint and the ledger.
