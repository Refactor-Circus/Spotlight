# Standards Feedback

Every time work has to break a standard, add a row. `/ring-master-discover-standards` reads this log, so changes to the shared standards are based on evidence.

| Date | Spec | Standard | Deviation | Why |
| --- | --- | --- | --- | --- |
| 2026-12-09 | 2026-12-09-1449-spotlight-first-party-product-analytics | models/stored-identifiers | Tracked events are identified by a `uuid` (exposed as `id` in resources, sent as Segment's `messageId` and the Elasticsearch `_id`), not a slug; the bigint `id` stays internal as the delivery cursor. | A tracked event has no natural slug, and the uuid doubles as the idempotency key at every destination and for client `message_id` dedupe (D-016). |
| 2026-12-09 | 2026-12-09-1449-spotlight-first-party-product-analytics | models/lifecycle-events | `RecordTrackedEventAction` stores the row with a query-builder `insertOrIgnore` on the unique `uuid`, so `TrackedEventCreating/CreatedEvent` do not fire for recorded events; the action's own `TrackedEventRecording/RecordedActionEvent` pair does. | The spec (task 3.4, criterion 15) requires an insert that is idempotent on the uuid, so a retried job never stores a second row; Eloquent's `create()` would throw on the duplicate instead. |
