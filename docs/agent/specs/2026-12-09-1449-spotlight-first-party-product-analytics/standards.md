# Standards for Spotlight

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | Record, deliver, replay and prune actions with event pairs; Spotlight's own events never tracked |
| actions/domain-guards | vendor/refactor-circus/standards/standards/actions/domain-guards.md | refactor-circus/standards@dev-main | Client event allowlist and property limits as field-keyed validation guards |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | config/spotlight.php: destinations, events map, client allowlist, redaction, retention, queue, tables |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | Destination contract, driver manager singleton, Segment/Elasticsearch behind adapters |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Requires Keystone only; Stretch suggested behind class_exists(); no package depends on Spotlight |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | Domains/TrackedEvent and Domains/Delivery |
| architecture/naming | vendor/refactor-circus/standards/standards/architecture/naming.md | refactor-circus/standards@dev-main | TrackedEventModel, RecordTrackedEventAction, TrackedEventRecordedActionEvent, DeliveryModel |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | Spotlight facade (track, extend, fake), final classes, custom drivers as the extension point |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | Provider wiring, publish tags, commands, middleware, schedule |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | RecordTrackedEventData, TrackEventData, ListTrackedEventsData, ReplayData |
| data/value-objects | vendor/refactor-circus/standards/standards/data/value-objects.md | refactor-circus/standards@dev-main | DeliveryStatus enum, destination config, Properties redaction helper |
| errors/exceptions | vendor/refactor-circus/standards/standards/errors/exceptions.md | refactor-circus/standards@dev-main | SpotlightException base, UnknownDestinationException, DeliveryFailedException |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | Policies for tracked events and deliveries; /track requires a signed-in user |
| http/request-persist | vendor/refactor-circus/standards/standards/http/request-persist.md | refactor-circus/standards@dev-main | TrackEventRequest and list/show requests persist through actions |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | TrackedEventResource and DeliveryResource shared by API and MCP |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | Domain routes files in one configurable group; POST {prefix}/track |
| models/lifecycle-events | vendor/refactor-circus/standards/standards/models/lifecycle-events.md | refactor-circus/standards@dev-main | Lifecycle event classes for both models |
| models/migrations | vendor/refactor-circus/standards/standards/models/migrations.md | refactor-circus/standards@dev-main | spotlight_tracked_events and spotlight_deliveries create migration |
| models/models | vendor/refactor-circus/standards/standards/models/models.md | refactor-circus/standards@dev-main | Two models with configurable tables and policies |
| models/stored-identifiers | vendor/refactor-circus/standards/standards/models/stored-identifiers.md | refactor-circus/standards@dev-main | uuid as the public identifier; host users by morph type + key |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | ArchTest preset |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Behaviour at the actions; surfaces test wiring only |
