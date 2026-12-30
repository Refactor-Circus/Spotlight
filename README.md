<div align="center">
    <h1>Spotlight</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/refactor-circus/spotlight"><img src="https://img.shields.io/packagist/v/refactor-circus/spotlight.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/spotlight"><img src="https://img.shields.io/packagist/php-v/refactor-circus/spotlight.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/spotlight"><img src="https://badge.laravel.cloud/badge/refactor-circus/spotlight?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/refactor-circus/spotlight/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/refactor-circus/spotlight/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/refactor-circus/spotlight"><img src="https://img.shields.io/packagist/dt/refactor-circus/spotlight.svg?style=flat-square" alt="Total Downloads"></a>
</p>

First-party product analytics for the Refactor Circus suite. Spotlight records what signed-in users do, in your application's own database, and delivers those events through [Impex](https://github.com/Refactor-Circus/Impex) to any destination: Segment, Elasticsearch (through [Stretch](https://github.com/Refactor-Circus/Stretch)), a log channel, or one of your own.

Any package, or your application, is tracked by making its events implement `Trackable`. Events you can't change, such as another package's action events, are tracked by naming them in config.

- [Installation](#installation)
- [Signed-in users only](#signed-in-users-only)
- [Tracking your own events](#tracking-your-own-events)
- [Tracking other packages' events](#tracking-other-packages-events)
- [Destinations](#destinations)
- [Replay, prune and forget](#replay-prune-and-forget)
- [The client helper](#the-client-helper)
- [Correlation ids](#correlation-ids)
- [JSON API and MCP](#json-api-and-mcp)
- [Privacy](#privacy)
- [Testing](#testing)
- [Configuration](#configuration)

## Installation

You can install the package via Composer:

```bash
composer require refactor-circus/spotlight
```

Spotlight requires [Impex](https://github.com/Refactor-Circus/Impex), which delivers events, [Keen](https://github.com/Refactor-Circus/Keen), which audits Spotlight's administrative actions and through which Spotlight serves its history, and [Laravel Passport](https://laravel.com/docs/passport), whose `auth:api` guard protects the JSON API by default. It builds on Keystone and Keen 4, Impex 5 and Stretch 1.2. Install and migrate them if your application doesn't have them yet. Keen 3.1 and later no longer load their migrations from the package, so publish Keen's migrations too: `php artisan migrate` creates Keen's audit tables only once they are published. If your application already ran them from Keen's package, follow Keen's v3.1.0 upgrade notes instead of publishing them.

Publish the config and the migrations, Keen's included, then migrate:

```bash
php artisan vendor:publish --tag="spotlight-config"
php artisan vendor:publish --tag="spotlight-migrations"
php artisan vendor:publish --tag="keen-migrations"
php artisan migrate
```

`--tag="spotlight"` publishes both at once. Spotlight does not load its migration from the package: `php artisan migrate` creates its tables only once you have published it. Upgrading from a version before 3.1 that already ran it? See the [changelog](CHANGELOG.md) before you publish.

Run a queue worker. Spotlight writes each event in a queued job (unless `spotlight.queue.sync` is on), and Impex runs every delivery on the queue:

```bash
php artisan queue:work
```

Run Laravel's scheduler, every minute:

```bash
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

Spotlight adds one scheduled entry per destination, which starts that destination's Impex delivery run. Impex adds its own sweep, `impex:tick`, which wakes sleeping runs and reclaims page sends whose worker died (it is on unless you set `impex.timers.enabled` to `false`; then schedule `$schedule->command('impex:tick')->everyMinute()` yourself). **Without the scheduler, nothing is ever delivered**: events are stored, but no destination receives them.

A fresh install delivers to no destination and accepts no client events. Add destinations in `spotlight.destinations` and client event names in `spotlight.client.events` when you want them.

## Signed-in users only

Spotlight tracks what signed-in users do. Guests are never tracked: an event with no user stores nothing and queues nothing, and `Spotlight::track()` returns `null`. There is no anonymous tracking and no identity stitching.

The user is:

- for a `Trackable` event, whatever its `trackUser()` returns
- for a mapped event, its public `user` property when it holds a user, otherwise the signed-in user
- for `Spotlight::track()`, the user you pass, otherwise the signed-in user
- for `POST {prefix}/track`, the user signed in through `spotlight.client.guards`

Each event is stored with the user's morph type and key.

## Tracking your own events

Make an event implement `RefactorCircus\Spotlight\Contracts\Trackable`, and use the `TracksEvent` trait to answer its three methods:

- `trackAs()`: the event's name. `TracksEvent` takes the class basename without `ActionEvent` or `Event`, as a headline: `CheckoutCompletedActionEvent` is tracked as "Checkout Completed".
- `trackProperties()`: the properties stored with it. Empty by default.
- `trackUser()`: the user. `TracksEvent` returns the event's public `actor` or `user` property, otherwise the signed-in user.

Override any of them. Names from `RefactorCircus\Spotlight\Enums\TrackedEventName`, Segment's e-commerce v2 names, keep your events consistent with every analytics tool. A checkout package's order event:

```php
namespace App\Checkout\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Enums\TrackedEventName;

final readonly class CheckoutCompletedActionEvent implements ActionFinishedEvent, Trackable
{
    use TracksEvent;

    public function __construct(
        public string $orderId,
        public float $total,
        public string $currency,
        public ?Authenticatable $actor = null,
    ) {}

    public function trackAs(): string
    {
        return TrackedEventName::OrderCompleted->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function trackProperties(): array
    {
        return ['order_id' => $this->orderId, 'total' => $this->total, 'currency' => $this->currency];
    }
}
```

Dispatching it stores one "Order Completed" event for the actor. A package that tags its events requires Spotlight; a host that doesn't want tracking turns it off with `spotlight.enabled`.

To track something that is not an event, call the facade:

```php
use RefactorCircus\Spotlight\Enums\TrackedEventName;
use RefactorCircus\Spotlight\Facades\Spotlight;

Spotlight::track('Report Exported', ['format' => 'csv']);

Spotlight::track(TrackedEventName::ProductViewed, ['product_id' => $product->id], $user);
```

`Spotlight::track(string|BackedEnum $event, array $properties = [], ?Authenticatable $user = null)` stores a `BackedEnum` name as its value. It returns the stored `TrackedEventModel`, the event queued to be stored (not saved yet), or `null` when nothing was tracked: no user, tracking off, or over the size limit.

Capture never breaks your request. Anything that throws on the way (your `trackProperties()`, a resolver, the queue) is reported with `report()` and the event is dropped. Events are captured when they are dispatched, so the request's context is kept, and written once any open database transaction commits: work that rolls back is never tracked. Spotlight listens only for `Trackable` and the mapped classes, never for every event.

Events in `spotlight.ignore` are never tracked, nor are Spotlight's own.

## Tracking other packages' events

Name any event class in `spotlight.events` to track it without changing it. An entry is either the name to track it as, or an array with the name (`as`) and a properties resolver: an invokable class, or a `[Class::class, 'method']` pair, that receives the event and returns its properties. Closures are not supported, because they break `php artisan config:cache`.

With [Polycart](https://github.com/Refactor-Circus/Polycart)'s cart events:

```php
// config/spotlight.php
use App\Analytics\CartProperties;
use RefactorCircus\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Polycart\Domains\CartLine\Events\LineAddedActionEvent;
use RefactorCircus\Polycart\Domains\Sharing\Events\CartSharedActionEvent;

'events' => [
    CartCreatedActionEvent::class => 'Cart Created',
    LineAddedActionEvent::class => [
        'as' => 'Product Added',
        'properties' => [CartProperties::class, 'lineAdded'],
    ],
    CartSharedActionEvent::class => [
        'as' => 'Cart Shared',
        'properties' => CartProperties::class,
    ],
],
```

```php
namespace App\Analytics;

use RefactorCircus\Polycart\Domains\CartLine\Events\LineAddedActionEvent;
use RefactorCircus\Polycart\Domains\Sharing\Events\CartSharedActionEvent;

final class CartProperties
{
    public function __invoke(CartSharedActionEvent $event): array
    {
        return ['cart_id' => $event->cart->getRouteKey()];
    }

    public function lineAdded(LineAddedActionEvent $event): array
    {
        return [
            'cart_id' => $event->cart->getRouteKey(),
            'quantity' => $event->line->quantity,
        ];
    }
}
```

The user is the event's public `user` property when it holds a user, otherwise the signed-in user. A class that is mapped and also `Trackable` is tracked once, as the map says.

## Destinations

Each entry of `spotlight.destinations` is a destination. It becomes an Impex outbound channel named `spotlight.{name}`, merged into `impex.channels` when the application boots (so `config:cache` keeps it), with:

- the transport Spotlight registers with Impex for its `driver`: `segment`, `elasticsearch` or `log`
- the body policy from `spotlight.delivery.body_policy`
- the flow `spotlight-page`, which sends each page, and `spotlight.delivery.tries` as its `retry`
- the secret keys in its `credentials`, which Impex never shows: the built-in `write_key` and `regulations_token`, any key listed in `spotlight.delivery.secret_keys`, and any key the destination's driver named to `Spotlight::extend()` (see [Custom destinations](#custom-destinations))
- every other driver key (`index`, `connection`, `workspace`, `channel`, `user_key`) in its `options`, which Impex's `describe()`, API and MCP tools do show. Never put a secret in a key that isn't one of the secret keys above.

A channel of the same name you define in `impex.channels` yourself is left alone, and one stored in Impex at runtime wins over both, as Impex resolves channels. Give such a channel `'flow' => 'spotlight-page'` as well: without it pages are still delivered and waited for, but a run notices the last one only at its next look (see below), and events your transport tracks while sending are recorded.

```php
// config/spotlight.php
'destinations' => [
    'segment' => [
        'driver' => 'segment',
        'events' => ['*'],
        'schedule' => '* * * * *',
        'batch_size' => 100,
        'write_key' => env('SEGMENT_WRITE_KEY'),
        // To forget users at Segment too:
        'regulations_token' => env('SEGMENT_REGULATIONS_TOKEN'),
        'workspace' => 'my-workspace',
    ],
    'search' => [
        'driver' => 'elasticsearch',
        'events' => ['Order*', 'Product Viewed'],
        'batch_size' => 500,
        'index' => 'tracked-events',
        'connection' => 'default',
    ],
    'audit-log' => [
        'driver' => 'log',
        'channel' => 'analytics',
    ],
],
```

- `events` picks what a destination receives: `*`, exact names, or a `Prefix*`. A destination with no `events` key receives every event; `'events' => []` receives none.
- `schedule` is a cron expression, every minute by default.
- `batch_size` is the most events sent in one page (100 by default).
- `segment` POSTs each page to Segment's `/v1/batch`, with basic auth from `write_key`. Each event carries `messageId` (the event's uuid), `userId` (the user's `user_key` attribute, the model key by default), `event`, `properties`, `context` and an ISO-8601 `timestamp`. Requests stay under 500 KB; an event over 32 KB is skipped and reported.
- `elasticsearch` sends each page as one Stretch bulk call into `index`, with each document's `_id` set to the event's uuid, on the Stretch `connection` (the default when none is named).
- `log` writes each page to the log `channel`.

### How delivery works

Each destination is drained by an Impex run of the `spotlight-deliver` flow, started on the destination's `schedule`. The run:

1. claims a window of events after the destination's cursor (at most `spotlight.delivery.max_per_run`)
2. hands it page by page to Impex with `batch()`, each page through `Impex::send('spotlight.{name}')`. Impex sends each page from a run of its own (the `spotlight-page` flow), up to `spotlight.delivery.tries` times, with the waits of `impex.outbound.retry.backoff` between tries
3. waits, holding no worker, until every page has arrived. The last page to arrive wakes it, and it looks for itself after 1, 2, 4 and 8 minutes and then every 15
4. moves the cursor past the window

A page is handed over once per run, even when its batch item is retried. When a page is given up, the run fails, once no other page of it is still being sent. A failed run leaves the cursor, so the next run sends the same events again. Segment and Elasticsearch are idempotent on the event's uuid, so a resend doesn't duplicate there. A run never starts while the destination's previous run is unfinished, so while a page is being retried (about 80 minutes at most by default) newer events wait behind it. A flow paused in Impex is skipped quietly. Destinations see an event about a minute, plus the settle window, after it happens.

**The settle window.** Ids are allocated at insert, but transactions can commit out of id order. `spotlight.delivery.settle_seconds` (30 by default) keeps delivery to events stored at least that long ago, so the cursor never passes an event still committing. A transaction that records an event and stays open longer than the window could still be skipped; Spotlight's own writes are a single insert. Raise the window if yours aren't.

**The ledger.** Every page sent is recorded in Impex's ledger on the channel `spotlight.{name}`, linked to its run, from the moment it is handed over: `sent_at` says when it arrived, and `failed()` that it was given up. A page's body there is the ids of its events, never the events: each attempt reads them from `spotlight_tracked_events` and formats them as it sends, so an event deleted in the meantime is not sent. `spotlight.delivery.body_policy` (`all`, `failures`, the default, or `none`) says which pages keep their ids once they are sent or given up; without them a page can't be replayed from Impex. Impex's own retention (`impex.retention.messages_days`) and `impex:prune` remove ledger rows. Batch items and runs hold only ids too. The built-in transports record a failure by its status and type, without the destination's answer, which may quote an event, and never a secret.

### Custom destinations

A destination's driver pairs a formatter, registered with `Spotlight::extend()`, with an Impex transport of the same name, registered with `Impex::transports()->extend()`. The formatter implements `RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination`: it turns one page of `TrackedEventModel`s into an Impex `OutboundMessage`, and states its size limits. Spotlight makes it through the container with the destination's name as `$destination` and its non-secret settings as `$options`.

```php
namespace App\Analytics;

use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

final class WebhookFormatter implements Destination
{
    public function __construct(
        public readonly string $destination = '',
        public readonly array $options = [],
    ) {}

    public function format(Collection $events): OutboundMessage
    {
        return OutboundMessage::json([
            'events' => $events->map(fn (TrackedEventModel $event): array => [
                'id' => $event->uuid,
                'event' => $event->event,
                'properties' => $event->properties,
                'occurred_at' => $event->occurred_at->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function limits(): array
    {
        return ['event_bytes' => null, 'request_bytes' => null];
    }
}
```

```php
// AppServiceProvider::boot()
use App\Analytics\WebhookFormatter;
use App\Analytics\WebhookTransport;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Spotlight\Facades\Spotlight;

// The third argument names the driver's secret keys: they go in the channel's credentials.
Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);
Impex::transports()->extend('webhook', fn ($app) => $app->make(WebhookTransport::class));
```

```php
// config/spotlight.php
'destinations' => [
    'hooks' => [
        'driver' => 'webhook',
        'url' => 'https://hooks.example.com/analytics',
        'api_key' => env('HOOKS_API_KEY'),
    ],
],
```

**Secrets of a custom driver.** A key holding a secret, such as `api_key` above, must be named as a secret, or it lands in the channel's `options`, which Impex's `describe()`, API and MCP tools show. Name it either as the third argument of `Spotlight::extend()` (for that driver's destinations), or in `spotlight.delivery.secret_keys` (for every destination):

```php
// config/spotlight.php
'delivery' => [
    // ...
    'secret_keys' => ['api_key'],
],
```

Either way it goes in the channel's `credentials` beside `write_key` and `regulations_token`, and is left out of the formatter's `$options`. Your transport reads it from the channel it is handed, `$channel->credentials['api_key']`. `secret_keys` is empty by default.

The transport implements Impex's `Transport` contract: `endpoint()` names where the page goes, and `send()` sends it and returns a `TransportResult`. Impex records both, so keep secrets and event data out of them, and out of any exception your formatter throws. An exception's message may quote a URL with a key in it, so catch it and scrub it; an answer may quote an event, so report its status:

```php
use Illuminate\Http\Client\Factory;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;

final class WebhookTransport implements Transport
{
    public function __construct(private readonly Factory $http) {}

    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return (string) $channel->option('url');
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        $key = (string) $channel->credentials['api_key'];

        try {
            $answer = $this->http->withToken($key)
                ->withBody($message->body ?? '', 'application/json')
                ->post((string) $channel->option('url'));
        } catch (\Throwable $e) {
            return TransportResult::failed(str_replace($key, '[redacted]', $e->getMessage()));
        }

        return $answer->successful()
            ? TransportResult::sent($answer->status())
            : TransportResult::failed('The hook refused the page.', $answer->status());
    }
}
```

A failed result is tried again, unless it says `retryable: false`. A transport that also implements `RefactorCircus\Spotlight\Domains\Destination\Contracts\ForgetsUsers` is asked to forget users (see below). `userIds()` names every id the user was sent under, and `forget()` takes those ids and answers with a `ForgetResult`: `ForgetResult::forgotten()` or `ForgetResult::failed()`. It may be asked twice for one user.

A destination whose driver has no formatter never stops your application from booting or recording. Its delivery run, `spotlight:replay` and `spotlight:forget` throw `UnknownDestinationException` naming it.

`Spotlight::destinations()` returns the destination registry: the configured names, each one's channel, filter, schedule and batch size, and the registered drivers.

## Replay, prune and forget

**Replay.** Send stored events to a destination again, as a `spotlight-deliver` run over a filtered window. It never moves the destination's cursor, and prints the Impex run id:

```bash
php artisan spotlight:replay segment --since=2026-12-01 --until=2026-12-08 --event="Order*" --user=42
```

Every option is optional; `--event` takes the same patterns as a destination's `events`. An unknown destination is refused before any run starts.

**Prune.** Delete events older than `spotlight.retention_days` (365 by default; `null` keeps them forever), in chunks of 1000. Schedule it daily:

```php
Schedule::command('spotlight:prune')->daily();
```

```bash
php artisan spotlight:prune
```

`TrackedEventModel` is `MassPrunable`, so `php artisan model:prune` prunes it too. Retention wins over delivery: Events not yet delivered are pruned too.

**Forget.** Delete everything Spotlight stored about a user, and ask each destination that can to forget them:

```bash
php artisan spotlight:forget 42 --type="App\Models\User"
```

```php
use RefactorCircus\Spotlight\Facades\Spotlight;

$forgotten = Spotlight::forget($user->getMorphClass(), $user->getKey());

$forgotten->deleted;       // how many events were deleted
$forgotten->destinations;  // ['segment' => 'forgotten', 'audit-log' => 'not supported']
```

`--type` defaults to the morph class of your `auth.providers.users.model`. The user is named by the type and key their events store, so it works after the user row is gone. Each destination is `forgotten`, `failed` or `not supported`:

- Elasticsearch deletes the user's documents by query on `userType` and `userId`.
- Segment receives a `SUPPRESS_WITH_DELETE` regulation through its Public API, only when the destination has `regulations_token` and `workspace`. Segment knows a user by `userId` alone, with no user type: if two of your user types share a key (user 5 and admin 5), forgetting one forgets the other's data at Segment too, and `spotlight:forget` warns about it. A `user_key` that is unique across user types, such as an email, avoids this.
- Every other destination is listed as "not supported".

Each request to a destination goes through Impex, so it is in the ledger. It is made at once rather than queued, so the answer is each destination's own.

**Pages on their way.** Forgetting deletes the user's events first and asks the destinations after, which settles what happens to pages in progress:

- **Not yet sent, waiting to be retried, given up, or replayed later, from Spotlight or from Impex's message page:** the page goes without the user's events. Everybody else's in it still go, in order. A page with nobody else's events in it sends nothing.
- **Being sent at that moment, or landed within the last minute:** it can't be called back, so its destination is asked twice: at once, and again by a `spotlight-forget-again` run once that attempt is over and has had a minute to land. The run needs the queue worker and `impex:tick`, is tried 5 times, and fails in Impex if the destination keeps refusing; then forget the user again. Until it is done the destination may hold the events of that one page.
- **A destination that can't forget** keeps what it has received, that page included. One that `failed` was not asked, or refused: forget the user again.

Some things are not covered. An event still on its way into `spotlight_tracked_events` when the user is forgotten (a `RecordTrackedEventJob` on the queue, or a request still open) is stored afterwards and delivered like any other: stop tracking the user and let the queue drain first. An index whose `refresh_interval` is over a minute may not show a page that has just landed to either request. And don't call `Spotlight::forget()` inside a database transaction: until it commits, other processes still see the events.

Forgetting is also `POST {prefix}/users/forget` and the `forget-spotlight-user-tool` MCP tool. Keen audits replay, prune and forget; recording and tracking are never audited, since one would fire for every event. Read the entries in Spotlight's history (see [JSON API and MCP](#json-api-and-mcp)). To keep Spotlight out of Keen's log altogether, add `spotlight` to `keen.ignore`.

## The client helper

`@refactor-circus/spotlight-client`, in `client/`, tracks events from a browser or a Nuxt app through `POST {prefix}/track`. It is not published to a registry: install it as a git dependency on the release tag, with pnpm's `path:` option:

```bash
pnpm add "@refactor-circus/spotlight-client@github:Refactor-Circus/Spotlight#v3.0.0&path:/client"
```

```ts
import { configureTracking, track, useTracking } from '@refactor-circus/spotlight-client';

// Once, where the app starts (a Nuxt plugin, for one).
configureTracking({ baseUrl: 'https://app.test/api/spotlight' });

// One request, no retry.
await track('Product Viewed', { product_id: 'p_1' });

// In a component: retries network errors, 408, 429 and 5xx with one message_id.
const { track: trackEvent } = useTracking();
await trackEvent('Product Viewed', { product_id: 'p_1' });
```

- Only names in `spotlight.client.events` are accepted; anything else gets a 422.
- `useTracking()` makes one `message_id` per event and sends it with every attempt, so a retried event is stored once.
- Neither throws into your code: each answers `{ ok: true, event }` or `{ ok: false, status, retryable, error }`, and passes failures to `onError`.
- `configureTracking()` also takes `headers` (an object, or a function called per request), `credentials` (default `same-origin`, so Passport's `laravel_token` cookie works), `attempts`, `retryDelay` and `onError`.
- `createSpotlightClient({ baseUrl })` is the typed [openapi-fetch](https://openapi-ts.dev/openapi-fetch/) client for the whole JSON API.

Client events are stored with `context.source` set to `client`. That field is how to tell them apart from server events of the same name.

The package is generated from `openapi.json`, which describes the JSON API. After an API change, regenerate both with `composer client:generate` (needs Node and npm). The client has its own Vitest suite, run in CI as a separate step from Pest:

```bash
cd client
npm ci
npm test
npm run typecheck
npm run build
```

## Correlation ids

The `spotlight.correlate` middleware gives each request one correlation id, stored in every event tracked during it as `context.correlation_id`, and echoed in the response's `X-Correlation-Id` header. An incoming `X-Correlation-Id` that is a valid uuid is kept; any other value is replaced.

Spotlight's own routes run it. Add it to your `web` and `api` groups so your own requests' events are correlated too:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->appendToGroup('web', 'spotlight.correlate');
    $middleware->appendToGroup('api', 'spotlight.correlate');
})
```

## JSON API and MCP

Under `spotlight.routes.prefix` (`api/spotlight`), behind `spotlight.routes.middleware` (`['api', 'auth:api']`):

| Route | Name | Permission |
| --- | --- | --- |
| `POST {prefix}/track` | `spotlight.track.store` | signed in through `spotlight.client.guards` |
| `GET {prefix}/events` | `spotlight.events.index` | `spotlight.events.view` |
| `GET {prefix}/events/{event}` | `spotlight.events.show` | `spotlight.events.view` |
| `GET {prefix}/destinations` | `spotlight.destinations.index` | `spotlight.destinations.view` |
| `POST {prefix}/users/forget` | `spotlight.users.forget` | `spotlight.users.forget` |
| `GET {prefix}/history` | `spotlight.history.index` | `spotlight.audit.view` |

- `POST {prefix}/track` takes `{event, properties, message_id?}` and answers 202 with the stored event. Guests get 401, a name not in `spotlight.client.events` 422, properties over the count or depth limits 422, a body over `spotlight.client.max_bytes` 413, and a user over the rate limit 429 with `Retry-After`. A repeated `message_id` from the same user stores nothing new. `occurred_at`, `user_id`, `context` and `id` from the client are ignored.
- `GET {prefix}/events` filters by `user`, `event`, `from` and `to`, and is cursor-paginated (`per_page` up to 100). Events are exposed by uuid, as `id`.
- `GET {prefix}/destinations` lists each destination's name, driver, `events` filter, cursor, how far behind it is, and its last Impex run. It never shows config values.
- `GET {prefix}/history` is Spotlight's history: who forgot users, replayed destinations and pruned events. Spotlight serves it through Keen (`Keen::historyRoutes('spotlight')`), in Spotlight's route group, and decides who may read it. A guest never may. The whole history needs `spotlight.audit.view`. One record's history (`subject_type` and `subject_id`) needs that, or `view` on the record, or `viewAny` on its class once the record is gone. It is not in `openapi.json` or the client, since Keen documents it. Turn it off with `spotlight.keen.history.routes` (`SPOTLIGHT_KEEN_HISTORY_ROUTES`; only the boolean `true` serves it, re-run `route:cache` after changing it).

No role is granted any permission by default, because stored properties may hold personal data, and a user's own events need `spotlight.events.view` too. Grant them in your role store (Guardian, for one), or with Gate abilities of the same names when you have none. `spotlight.authorization.enabled` turns the checks off; leave it on in production. To change who may do what, point a model at your own policy in `spotlight.policies`.

The MCP server (`spotlight.mcp`) offers the same payloads, errors and checks: `list-spotlight-events-tool`, `show-spotlight-event-tool`, `list-spotlight-destinations-tool`, `track-spotlight-event-tool` and `forget-spotlight-user-tool`, and, while `spotlight.keen.history.mcp` (`SPOTLIGHT_KEEN_HISTORY_MCP`) is the boolean `true`, Keen's `list-spotlight-history-tool` under the history's rule (the server adds it with `Keen::historyTools('spotlight')`). It is served over HTTP at `mcp/spotlight` behind `auth:api`, and locally as `php artisan mcp:start spotlight` while `APP_ENV` is `local`.

## Privacy

- **Redaction.** Before anything is stored, on every path (`Trackable` events, mapped events, `Spotlight::track()` and `POST /track`), properties whose key names a password, token, secret, code, cvv, cvc, card_number, pan, iban, credential, authorization, api_key, private_key or ssn are dropped, at any depth. Keys are matched case-insensitively on their words, in snake, kebab or camel case: `access_token` and `discountCode` are dropped, `company` and `expand` are kept. Add your own keys in `spotlight.redact`. Values that are neither scalars nor arrays are stored as their type, and levels deeper than `spotlight.client.max_depth` are dropped.
- **Redaction is by key only.** A secret or an email address inside a free-text value is stored as it is. Never put personal data in a property whose key doesn't say so.
- **IP addresses.** The raw ip is never stored. Turn on `spotlight.context.hash_ip` to store it as an HMAC keyed by your application key. Rotating `APP_KEY` changes every later hash.
- **Session ids.** The raw session id is never stored, sent to a destination or shown. While there is a session, `context.session_id` is an HMAC of the session id keyed by your application key, the same for every event of that session, so events can still be grouped by session. Rotating `APP_KEY` changes every later session hash, so a session's events from before and after a rotation no longer match. Without an application key no session id is stored.
- **Size limit.** An event whose properties, JSON-encoded after redaction, are over `spotlight.limits.max_bytes` (64 KB) is dropped and reported, never truncated.
- **Retention.** `spotlight:prune` deletes events older than `spotlight.retention_days`, delivered or not.
- **Forget.** `spotlight:forget` deletes a user's events and asks Elasticsearch and Segment to forget them.
- **Copies in Impex.** Neither `spotlight:forget` nor `spotlight:prune` edits Impex's ledger. Pages are there as event ids, with no event data. A request to forget a user is there too, and names them, under the body policy: with the default `failures` only one that failed keeps its body. A replay started for one user (`--user`) keeps that user's key in its run. Pages kept by Spotlight 4 hold whole events until Impex's retention removes them; they are never sent again.

## Testing

Fake Spotlight in your tests. Nothing is stored, queued, delivered or sent, but the user resolution, redaction, size limit and each destination's `events` filter still run against your config:

```php
use App\Checkout\Events\CheckoutCompletedActionEvent;
use RefactorCircus\Spotlight\Enums\TrackedEventName;
use RefactorCircus\Spotlight\Facades\Spotlight;

it('tracks the completed order', function (): void {
    $fake = Spotlight::fake();
    $user = User::factory()->create();

    event(new CheckoutCompletedActionEvent('o_1', 42.0, 'USD', $user));

    $fake->assertTracked(TrackedEventName::OrderCompleted, fn (string $name, array $properties, $tracked): bool => $properties['order_id'] === 'o_1' && $tracked->is($user));
    $fake->assertSentTo('segment', 'Order Completed');
    $fake->assertNotTracked('Order Refunded');
});

it('tracks nothing for a guest', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Report Exported');

    $fake->assertNothingTracked();
});
```

- `assertTracked($name, ?callable)`: an event of that name was tracked; the callable receives the name, the redacted properties and the user.
- `assertNotTracked($name, ?callable)`: none was, or none that passes the callable.
- `assertNothingTracked()`: nothing was tracked at all.
- `assertSentTo($destination, $name)`: the event was tracked and the destination's `events` filter matches it.

`$fake->tracked()` and `$fake->sent()` list what was recorded.

## Configuration

Every section of `config/spotlight.php` has a comment explaining it.

| Key | What it does |
| --- | --- |
| `spotlight.enabled` | Track anything at all (`SPOTLIGHT_ENABLED`). Off, nothing is recorded; reading and delivery keep working. |
| `spotlight.tables` | The table names: `tracked_events`, `destination_cursors`. |
| `spotlight.database` | `connection`: the connection Spotlight's tables live on. |
| `spotlight.queue` | `connection` and `queue` of the record job; `sync` writes inline instead. |
| `spotlight.events` | The map of event classes tracked without `Trackable`. |
| `spotlight.ignore` | Event classes never tracked. |
| `spotlight.redact` | Extra property keys dropped before storing. |
| `spotlight.limits` | `max_bytes`: the largest properties on every path (64 KB). |
| `spotlight.client` | `POST /track`: the `events` allowlist (empty), `guards` (`['api']`), `max_properties`, `max_depth`, `max_bytes` and `rate_limit`. |
| `spotlight.context` | `hash_ip`: store an HMAC of the ip (off). |
| `spotlight.retention_days` | Days kept before `spotlight:prune` deletes them (365; `null` keeps forever). |
| `spotlight.delivery` | `settle_seconds` (30), `max_per_run` (50000), `tries` (5), `body_policy` (`failures`) and `secret_keys` (`[]`, extra destination keys sent as channel credentials). |
| `spotlight.destinations` | Where events are delivered, by name (none). |
| `spotlight.routes` | `enabled`, `prefix` (`api/spotlight`) and `middleware` (`['api', 'auth:api']`) of the JSON API. |
| `spotlight.mcp` | The web and local MCP servers. |
| `spotlight.keen` | `history.routes` and `history.mcp`: serve Keen's history route and MCP tool (both on; only the boolean `true` serves). |
| `spotlight.authorization` | `enabled`: check the policies (on). |
| `spotlight.policies` | The policy for each Spotlight model. |

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Spotlight! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Jay Fletcher](https://github.com/refactor-circus)
- [All Contributors](../../contributors)

## License

Spotlight is open-sourced software licensed under the [MIT license](LICENSE.md).
