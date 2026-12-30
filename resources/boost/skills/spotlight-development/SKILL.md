---
name: spotlight-development
description: >
  Track what signed-in users do with Spotlight (refactor-circus/spotlight): tag events with Trackable,
  map other packages' events in config, call Spotlight::track(), deliver through Impex to Segment,
  Elasticsearch or custom destinations, replay, prune and forget, and fake it in tests.
license: MIT
metadata:
  author: Jay Fletcher
---

# Spotlight

Use this skill when a Laravel application or package needs product analytics with Spotlight: recording events for signed-in users in the app's own database and delivering them through Impex.

## Primary Goal

- track the right events, for the right user, with no secrets in their properties, delivered to the destinations the app configures

## Workflow

### 1. Install and run the scheduler

- `composer require refactor-circus/spotlight`; it builds on Keystone and Keen 4 and Impex 5, and requires Impex (delivery), Keen (audits replay, prune and forget; Spotlight serves the history through it), Stretch (Elasticsearch) and Laravel Passport (`auth:api` on the JSON API).
- `php artisan vendor:publish --tag="spotlight-config"`, `php artisan vendor:publish --tag="spotlight-migrations"` (or `--tag="spotlight"`), `php artisan vendor:publish --tag="keen-migrations"` (Keen 3.1+ no longer loads its migrations, so its audit tables exist only once published), then `php artisan migrate`. Spotlight never loads its migration from the package; the host must publish it.
- Run a queue worker and Laravel's scheduler (`php artisan schedule:run` every minute). Spotlight schedules one delivery entry per destination, and Impex schedules its sweep, `impex:tick`. Without the scheduler nothing is ever delivered. A delivery run waits, unfinished, until Impex has sent its pages, each from its own `spotlight-page` run; read a page's outcome from its ledger message.
- Fresh installs deliver nowhere (`spotlight.destinations` is empty) and accept no client events (`spotlight.client.events` is empty).

### 2. Pick how each event is tracked

- An event the app or package owns: implement `RefactorCircus\Spotlight\Contracts\Trackable` and use `RefactorCircus\Spotlight\Concerns\TracksEvent`. The name defaults to the class basename without `ActionEvent`/`Event`, as a headline; override `trackAs()` with a `RefactorCircus\Spotlight\Enums\TrackedEventName` value when one fits, and `trackProperties()` to add properties. The user is the event's public `actor` or `user`, else the signed-in user.
- An event the app can't change (another package's): map it in `spotlight.events` as `Class::class => 'Name'` or `Class::class => ['as' => 'Name', 'properties' => Resolver::class]` (or `[Resolver::class, 'method']`). Never a closure: it breaks `config:cache`.
- Something that is not an event: `Spotlight::track('Name', $properties, $user)`. A `BackedEnum` name is stored as its value; it returns `null` when nothing is tracked.
- Guests are never tracked. Use `spotlight.ignore` to skip a class, and `spotlight.enabled` to turn tracking off.
- Each event's `context` holds the surface, `correlation_id`, `user_agent`, the owning package and the event class. `context.session_id` (while there is a session) and `context.ip` (only with `spotlight.context.hash_ip`) are HMACs keyed by the app key, never the raw values; rotating `APP_KEY` changes every later hash.

### 3. Configure destinations

- Each `spotlight.destinations` entry becomes the Impex outbound channel `spotlight.{name}`: `driver` (`segment`, `elasticsearch`, `log` or a custom one), `events` (`*`, exact names, `Prefix*`), `schedule` (cron, every minute by default) and `batch_size`.
- Secrets go only in secret keys, which land in the channel's credentials: the built-in `write_key` and `regulations_token`, keys listed in `spotlight.delivery.secret_keys` (empty by default), and keys a driver names to `Spotlight::extend()`. Every other key (`index`, `connection`, `workspace`, `channel`, `user_key`, a custom `url`) lands in the channel's options, which Impex's `describe()`, API and MCP show.
- Tune delivery with `spotlight.delivery`: `settle_seconds` (the settle window, 30), `max_per_run`, `tries`, `body_policy` (`failures` by default: once a page is sent or given up, the ledger keeps only failed pages' event ids; it never holds event data) and `secret_keys`.
- For a custom destination, register a formatter implementing `RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination` with `Spotlight::extend('name', Formatter::class, ['api_key'])` (the third argument, optional, names the driver's secret keys) and a transport of the same name with `Impex::transports()->extend()`; the transport reads secrets from `$channel->credentials`. The transport's `send()` returns Impex's `TransportResult` and `endpoint()` names the target; Impex records both, so catch exceptions, scrub secrets from their messages and never quote event data. The formatter runs at each attempt, on the events still stored. `Spotlight::destinations()` returns the destination registry.

### 4. Operate it

- `php artisan spotlight:replay {destination} --since= --until= --event= --user=` resends stored events without moving the cursor.
- `php artisan spotlight:prune` deletes events older than `spotlight.retention_days` (schedule it daily); undelivered events are pruned too.
- `php artisan spotlight:forget {user} --type=` or `Spotlight::forget($userType, $userId)` deletes a user's events and asks Elasticsearch and Segment to forget them.
- Add the `spotlight.correlate` middleware to the host's `web` and `api` groups to correlate events per request.

### 5. Expose and secure the API

- `spotlight.routes` (prefix `api/spotlight`, middleware `['api', 'auth:api']`) serves `POST /track`, `GET /events`, `GET /events/{event}`, `GET /destinations` and `POST /users/forget`. `POST /track` authenticates with `spotlight.client.guards` and honours `spotlight.client` limits.
- Grant `spotlight.events.view`, `spotlight.destinations.view`, `spotlight.users.forget` and `spotlight.audit.view` on purpose: no role has them by default. Keep `spotlight.authorization` enabled; swap policies in `spotlight.policies`.
- Spotlight serves Keen's history at `GET {prefix}/history` (`spotlight.history.index`, `Keen::historyRoutes('spotlight')`) and as `list-spotlight-history-tool` (`Keen::historyTools('spotlight')` in `SpotlightServer::createContext()`), while `spotlight.keen.history.routes` / `spotlight.keen.history.mcp` are the boolean `true` (both on by default). Spotlight's rule decides who reads it: never a guest, the whole history with `spotlight.audit.view`, one record's history with `view` on the record (`viewAny` on its class once it is gone). Keen audits only replay, prune and forget; the record and track action events implement Keen's `RefactorCircus\Keen\Contracts\UnauditedActionEvent`.
- `spotlight.mcp` serves the MCP tools `list-spotlight-events-tool`, `show-spotlight-event-tool`, `list-spotlight-destinations-tool`, `track-spotlight-event-tool` and `forget-spotlight-user-tool`.
- Front ends use `@refactor-circus/spotlight-client`: `track()` and the `useTracking()` composable.

### 6. Test with the fake

- `$fake = Spotlight::fake()` stores, queues, delivers and sends nothing, but still resolves the user, redacts, applies the size limit and each destination's `events` filter.
- Assert with `assertTracked($name, ?callable)` (the callable gets the name, redacted properties and user), `assertNotTracked($name, ?callable)`, `assertNothingTracked()` and `assertSentTo($destination, $name)`.

## Rules, References, and Templates

Read before executing:

- `config/spotlight.php` after publishing: every section has a banner. Its top-level keys are `spotlight.enabled`, `spotlight.tables`, `spotlight.database`, `spotlight.queue`, `spotlight.events`, `spotlight.ignore`, `spotlight.redact`, `spotlight.limits`, `spotlight.client`, `spotlight.context`, `spotlight.retention_days`, `spotlight.delivery`, `spotlight.destinations`, `spotlight.routes`, `spotlight.mcp`, `spotlight.keen`, `spotlight.authorization` and `spotlight.policies`.
- The package README, sections "Destinations", "Privacy" and "Testing".

## Examples

A checkout package's order event:

```php
use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Enums\TrackedEventName;

final readonly class OrderCompletedEvent implements Trackable
{
    use TracksEvent;

    public function __construct(public string $orderId, public float $total, public ?Authenticatable $actor = null) {}

    public function trackAs(): string
    {
        return TrackedEventName::OrderCompleted->value;
    }

    public function trackProperties(): array
    {
        return ['order_id' => $this->orderId, 'total' => $this->total];
    }
}
```

Tracking another package's events and delivering them to Segment:

```php
// config/spotlight.php
use App\Analytics\CartProperties;
use RefactorCircus\Polycart\Domains\Cart\Events\CartCreatedActionEvent;

'events' => [
    CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => CartProperties::class],
],
'destinations' => [
    'segment' => ['driver' => 'segment', 'events' => ['*'], 'write_key' => env('SEGMENT_WRITE_KEY')],
],
```

Tracking from code and testing it:

```php
use RefactorCircus\Spotlight\Facades\Spotlight;

Spotlight::track('Report Exported', ['format' => 'csv']);

$fake = Spotlight::fake();
Spotlight::track('Report Exported', ['format' => 'csv'], $user);
$fake->assertTracked('Report Exported', fn (string $name, array $properties): bool => $properties['format'] === 'csv');
$fake->assertSentTo('segment', 'Report Exported');
```

## Anti-patterns

- Putting personal data or secrets in properties under keys that don't say so: redaction is by key only.
- Putting a destination secret in a key that isn't a secret key (`write_key`, `regulations_token`, one in `spotlight.delivery.secret_keys` or one named to `Spotlight::extend()`): other keys are shown by Impex.
- Using a closure in `spotlight.events`, or expecting guests to be tracked.
- Forgetting the scheduler or `impex:tick`, then wondering why nothing is delivered.
- Listening for every event (`Event::listen('*')`) to feed Spotlight; tag or map events instead.
- Asserting on the database in tests instead of `Spotlight::fake()`.
