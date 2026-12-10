# Roadmap

## v1: tracking (spec 2026-12-09-1449-spotlight-first-party-product-analytics)

- Capture any `Trackable` event, or any event class named in `spotlight.events`, for signed-in users, with redaction, a size limit and server-built context.
- Store events in the host's database (`spotlight_tracked_events`), with retention and per-user forget.
- Deliver through Impex: each destination is an outbound channel, drained once a minute by a scheduled `spotlight-deliver` flow run per destination. Drivers: Segment, Elasticsearch (through Stretch), log, and custom formatters.
- `POST /track` for client events, list/show reads, destinations, replay, prune and forget, as a JSON API, MCP tools and commands.
- `@refactor-circus/spotlight-client` with `track()` and the Nuxt `useTracking()` composable.

## Planned

- Segment `identify`, `page`, `group` and `alias` calls.
- Real-time (sub-minute) delivery.
- Aggregates (an aggregate table or partitioning for high volume).

## Not planned

- Anonymous tracking and identity stitching.
- Dashboards and funnels in Spotlight itself.
- Consent or opt-out management.
