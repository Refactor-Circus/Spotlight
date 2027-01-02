<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Tracking
    |--------------------------------------------------------------------------
    |
    | enabled: Spotlight records what signed-in users do: every event that
    |          implements Spotlight's `Trackable`, every event class mapped in
    |          `events` below, `Spotlight::track()` and `POST /track`. Turn
    |          it off (SPOTLIGHT_ENABLED=false) to record nothing at all
    |          without uninstalling Spotlight; reading what is stored and
    |          delivering it keep working.
    |
    | Guests are never tracked: an event with no signed-in user stores nothing.
    |
    */

    'enabled' => filter_var(env('SPOTLIGHT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each of Spotlight's records lives in: `tracked_events` holds
    | one row per tracked event and `destination_cursors` how far each
    | destination has been delivered. Rename them here before running the
    | migrations; the models and the migration all read these names. A
    | published config that lists only some tables keeps the defaults for
    | the rest.
    |
    */

    'tables' => [
        'tracked_events' => 'spotlight_tracked_events',
        'destination_cursors' => 'spotlight_destination_cursors',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | connection: The database connection Spotlight's tables live on
    |             (SPOTLIGHT_DB_CONNECTION). Null, the default, is the
    |             application's default connection. Point it at a dedicated
    |             connection to keep a high volume of events off the main
    |             database; set it before running the migrations. The user
    |             filter and the forget command only read Spotlight's own
    |             tables, so the host's users may live elsewhere.
    |
    */

    'database' => [
        'connection' => env('SPOTLIGHT_DB_CONNECTION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Spotlight captures an event while it is dispatched (name, user,
    | redacted properties, context) without touching the database, then
    | writes the row in a queued job once any open transaction commits.
    |
    | connection: The queue connection the record job runs on
    |             (SPOTLIGHT_QUEUE_CONNECTION). Null uses the default.
    | queue:      The queue name (SPOTLIGHT_QUEUE). Null uses the
    |             connection's default queue.
    | sync:       Write the row inline instead of queueing it
    |             (SPOTLIGHT_QUEUE_SYNC). Off by default; turn it on only
    |             where a queue worker is not available, since every tracked
    |             event then adds a database write to the request.
    |
    */

    'queue' => [
        'connection' => env('SPOTLIGHT_QUEUE_CONNECTION'),
        'queue' => env('SPOTLIGHT_QUEUE'),
        'sync' => filter_var(env('SPOTLIGHT_QUEUE_SYNC', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mapped events
    |--------------------------------------------------------------------------
    |
    | events: Event classes Spotlight tracks although they do not implement
    |         `Trackable`, such as another package's action events. Any event
    |         class may be named. Each entry is one of:
    |
    |             CartCreatedActionEvent::class => 'Cart Created',
    |             OrderPlacedActionEvent::class => [
    |                 'as' => 'Order Completed',
    |                 'properties' => OrderProperties::class,
    |             ],
    |
    | `properties` is an invokable class or a [Class::class, 'method'] pair
    | that receives the event and returns its properties. Closures are not
    | supported: they break `php artisan config:cache`. The user is the
    | event's `user` property when it has one, else the signed-in user.
    |
    | The suite's packages name their own events in `{package}.spotlight.events`
    | and switch them with `{package}.spotlight.enabled`. An event named here
    | is tracked as this map says instead.
    |
    | Spotlight listens only for `Trackable`, the classes named here and those
    | the packages name, never for every event.
    |
    */

    'events' => [],

    /*
    |--------------------------------------------------------------------------
    | Ignored events
    |--------------------------------------------------------------------------
    |
    | ignore: Event classes never tracked, even when they implement
    |         `Trackable` or are mapped above. Spotlight's own events are
    |         never tracked either way.
    |
    */

    'ignore' => [],

    /*
    |--------------------------------------------------------------------------
    | Redaction
    |--------------------------------------------------------------------------
    |
    | redact: Extra property keys dropped before an event is stored, at any
    |         depth. Keys naming a password, token, secret, code, cvv, cvc,
    |         card_number, pan, iban, credential, authorization, api_key,
    |         private_key or ssn are always dropped, matched case-insensitively
    |         on the key's words (snake, kebab or camel case).
    |
    | Redaction is by key only: a secret or an email address inside a free
    | text value is stored as it is. Never put personal data in a property
    | whose key does not say so.
    |
    */

    'redact' => [],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | limits.max_bytes: The largest an event's properties may be, JSON
    |                   encoded after redaction, on every path into storage.
    |                   A larger event is dropped and reported, never
    |                   truncated. 64 KB by default.
    |
    */

    'limits' => [
        'max_bytes' => 65536,
    ],

    /*
    |--------------------------------------------------------------------------
    | Client events
    |--------------------------------------------------------------------------
    |
    | Browsers and apps track events through `POST {prefix}/track` and the
    | `track-spotlight-event-tool` MCP tool, as the signed-in user. Anything
    | a client sends is untrusted, so the client surface is narrow by
    | default.
    |
    | events:         The event names a client may track. Empty, the
    |                 default, accepts none: every client event is refused.
    | guards:         The auth guards that may call `POST /track`. Passport's
    |                 `api` guard by default; add `sanctum` or `web` to
    |                 accept those users too. A guest always gets a 401.
    | max_properties: The most properties a client event may carry.
    | max_depth:      How deeply a client event's properties may nest.
    | max_bytes:      The largest request body accepted, refused with a 413
    |                 before it is validated. 32 KB by default.
    | rate_limit:     How many events one user may track in `decay_seconds`
    |                 (`attempts`); further calls get a 429 with Retry-After.
    |
    | Client events are stored with `context.source` set to `client`, so they
    | can be told apart from server events of the same name.
    |
    */

    'client' => [
        'events' => [],
        'guards' => ['api'],
        'max_properties' => 50,
        'max_depth' => 5,
        'max_bytes' => 32768,
        'rate_limit' => [
            'attempts' => 60,
            'decay_seconds' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Context
    |--------------------------------------------------------------------------
    |
    | Every stored event carries a context: the surface it came through, the
    | request's correlation id, the session id while there is a session, the
    | user agent, the Keystone package that owns the event class, and the
    | event class itself.
    |
    | hash_ip: Also store the caller's ip address, as an HMAC keyed by the
    |          application key (SPOTLIGHT_HASH_IP). Off by default; the raw
    |          ip is never stored. Rotating APP_KEY changes every later hash.
    |
    */

    'context' => [
        'hash_ip' => filter_var(env('SPOTLIGHT_HASH_IP', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | retention_days: `php artisan spotlight:prune` (or `model:prune`) deletes
    |                 tracked events older than this many days; schedule it.
    |                 Null keeps them forever. Retention wins over delivery:
    |                 events not yet delivered are pruned too. Copies in
    |                 Impex's ledger follow Impex's own retention.
    |
    */

    'retention_days' => 365,

    /*
    |--------------------------------------------------------------------------
    | Delivery
    |--------------------------------------------------------------------------
    |
    | Each destination is drained by an Impex `spotlight-deliver` run on its
    | own schedule, page by page, and every page sent is recorded in Impex's
    | ledger. Impex's scheduler and sweep (`impex:tick`) must run, or nothing
    | is ever delivered.
    |
    | settle_seconds: Only events stored at least this long ago are
    |                 delivered, so a transaction still committing is never
    |                 skipped. 30 seconds by default.
    | max_per_run:    The most events one run delivers to a destination; the
    |                 rest wait for the next run.
    | tries:          Attempts per page before the run fails. A failed run
    |                 leaves the destination's cursor, so the next run sends
    |                 the same events again.
    | body_policy:    Which page bodies Impex's ledger keeps for Spotlight's
    |                 channels: `all`, `failures` (the default) or `none`.
    |                 Bodies hold event properties, which may be personal
    |                 data.
    | secret_keys:    Extra destination keys that are secrets, such as a
    |                 custom driver's `api_key`. Like the built-in
    |                 `write_key` and `regulations_token`, they go in the
    |                 Impex channel's `credentials`, which are never shown,
    |                 instead of its `options`. A custom driver can also
    |                 name its own as the third argument of
    |                 Spotlight::extend(). None by default.
    |
    */

    'delivery' => [
        'settle_seconds' => 30,
        'max_per_run' => 50000,
        'tries' => 5,
        'body_policy' => 'failures',
        'secret_keys' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Destinations
    |--------------------------------------------------------------------------
    |
    | destinations: Where tracked events are delivered, by name. None by
    |               default: a fresh install sends nothing anywhere. Each
    |               entry becomes an Impex outbound channel named
    |               `spotlight.{name}`. A channel of that name in
    |               `impex.channels`, or stored in Impex, wins.
    |
    | driver:     `segment`, `elasticsearch`, `log`, or a formatter
    |             registered with Spotlight::extend().
    | events:     Which events go there: `*`, exact names, or `Prefix*`.
    | schedule:   A cron expression; every minute by default.
    | batch_size: The most events sent per page.
    |
    | Driver keys:
    |
    | - segment:       `write_key` and, to forget users at Segment,
    |                  `regulations_token` and `workspace`. `user_key` is
    |                  the user attribute sent as userId (the model key by
    |                  default).
    | - elasticsearch: `index`, and `connection`, the Stretch connection.
    | - log:           `channel`, the log channel written to.
    |
    | Secrets (`write_key`, `regulations_token`, and the keys listed in
    | `delivery.secret_keys` or passed to Spotlight::extend()) go in the Impex
    | channel's `credentials`, which are never shown. Every other key goes in
    | its `options`, which Impex's describe(), API and MCP tools show: never
    | put a secret anywhere else. Read secrets from the environment:
    |
    |     'segment' => [
    |         'driver' => 'segment',
    |         'events' => ['*'],
    |         'schedule' => '* * * * *',
    |         'batch_size' => 100,
    |         'write_key' => env('SEGMENT_WRITE_KEY'),
    |     ],
    |     'search' => [
    |         'driver' => 'elasticsearch',
    |         'events' => ['Order*', 'Product Viewed'],
    |         'batch_size' => 500,
    |         'index' => 'tracked-events',
    |         'connection' => 'default',
    |     ],
    |
    */

    'destinations' => [],

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | The JSON API (`spotlight.*`: track, list and show events, list
    | destinations, forget a user) is served under `prefix` behind
    | `middleware`. Every route also runs `spotlight.correlate`.
    |
    | enabled:    Serve the routes (SPOTLIGHT_ROUTES_ENABLED). On by default.
    | prefix:     The URL prefix (`api/spotlight`).
    | middleware: The route middleware. It runs behind Laravel Passport's
    |             `auth:api` by default, so install Passport. To keep
    |             another guard, replace `auth:api` (`['api',
    |             'auth:sanctum']`), but always keep an authentication
    |             middleware here: stored events may hold personal data.
    |             `POST /track` authenticates with `client.guards` instead.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('SPOTLIGHT_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'api/spotlight',
        'middleware' => ['api', 'auth:api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP
    |--------------------------------------------------------------------------
    |
    | Spotlight's MCP server (list and show events, list destinations, track
    | an event, forget a user), with the JSON API's payloads and checks.
    |
    | web:   Serve it over HTTP at `route`, behind `middleware`
    |        (SPOTLIGHT_MCP_WEB_ENABLED). On by default, behind Passport's
    |        `auth:api` like the JSON API; replace it to keep another guard,
    |        but always keep an authentication middleware here.
    | local: Serve it over stdio as `php artisan mcp:start spotlight`
    |        (`handle`). On only while APP_ENV is `local`
    |        (SPOTLIGHT_MCP_LOCAL_ENABLED).
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('SPOTLIGHT_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/spotlight',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('SPOTLIGHT_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'spotlight',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Auditing
    |--------------------------------------------------------------------------
    |
    | refactor-circus/keen, the suite's audit log, records Spotlight's own
    | changes: forgetting a user, replaying a destination and pruning.
    | Tracking an event is never recorded.
    |
    | enabled: On by default (SPOTLIGHT_AUDIT_ENABLED). Off, Keen records
    |          nothing of Spotlight's. With Laravel Pennant this is only the starting
    |          value of the `spotlight.keen` flag, which then decides, for
    |          everyone.
    |
    */

    'audit' => [
        'enabled' => filter_var(env('SPOTLIGHT_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Keen
    |--------------------------------------------------------------------------
    |
    | refactor-circus/keen records Spotlight's administrative actions (forget,
    | replay, prune), and Spotlight serves that history through Keen: the
    | `GET {prefix}/history` route (`spotlight.history.index`, behind the
    | route middleware above) and the `list-spotlight-history-tool` MCP tool.
    | Who may read it is decided below (`spotlight.audit.view`). Each flag is
    | read strictly: only the boolean true serves.
    |
    | history.routes: Register the history route (SPOTLIGHT_KEEN_HISTORY_ROUTES).
    |                 On by default. Re-run `route:cache` after changing it.
    | history.mcp:    Offer the history tool on Spotlight's MCP server
    |                 (SPOTLIGHT_KEEN_HISTORY_MCP). On by default.
    |
    */

    'keen' => [
        'history' => [
            'routes' => filter_var(env('SPOTLIGHT_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
            'mcp' => filter_var(env('SPOTLIGHT_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | authorization.enabled: On (the default, SPOTLIGHT_AUTHORIZATION_ENABLED),
    |          the JSON API and the MCP tools act as the signed-in user and
    |          check the policies below. Off, every signed-in caller may read
    |          every user's events and forget users. This is a security
    |          setting: leave it on in production.
    |
    | The bundled policies ask the role store (Guardian), or the Gate without
    | one, for these permissions. No role is granted any of them by default,
    | since stored properties may hold personal data:
    |
    | - `spotlight.events.view`: list and show tracked events, anyone's,
    |   including the caller's own.
    | - `spotlight.destinations.view`: list destinations and their progress.
    | - `spotlight.users.forget`: forget a user.
    | - `spotlight.audit.view`: read Spotlight's history (forget, replay and
    |   prune), which Keen records and Spotlight serves through it at
    |   `GET {prefix}/history` and as the `list-spotlight-history-tool` MCP
    |   tool (see Keen above). A guest never may; one
    |   record's history also opens to `view` on that record.
    |
    | policies: The policy the Gate uses for each Spotlight model. Point a
    |           model at a class of your own to change who may do what.
    |
    */

    'authorization' => [
        'enabled' => filter_var(env('SPOTLIGHT_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'policies' => [
        TrackedEventModel::class => TrackedEventPolicy::class,
        DestinationCursorModel::class => DestinationPolicy::class,
    ],

];
