<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\RecordTrackedEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\InvalidEventMapException;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\PropertiesTooLargeException;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Jobs\RecordTrackedEventJob;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\IpHash;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\PackageEventProperties;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\Redactor;
use RefactorCircus\Spotlight\Spotlight;
use RefactorCircus\Spotlight\Support\Correlation;
use RefactorCircus\Spotlight\Support\Reentrancy;
use RefactorCircus\Spotlight\Testing\SpotlightFake;
use Throwable;

/**
 * Turns events into tracked events, as they are dispatched.
 *
 * It listens only for `Trackable`, the classes mapped in `spotlight.events`
 * and those the packages name in their own config (never every event), and runs synchronously on the
 * request without touching the database: it resolves the name, the user and
 * the properties, redacts them, applies the size limit, builds the context,
 * and assigns the uuid and `occurred_at`. The row is then written once any
 * open transaction commits: by a queued RecordTrackedEventJob, or inline
 * with `spotlight.queue.sync`.
 *
 * Nothing is captured for a guest, for an event in `spotlight.ignore`, for
 * Spotlight's own events, while the `tracking` feature is off, or while
 * Spotlight is recording or delivering.
 *
 * Capture never breaks the host: anything that throws on the way, from the
 * event's own methods to the queue, is reported and the event is dropped.
 */
final class EventCapture
{
    /**
     * The `context.source` of an event a client tracked.
     */
    public const string CLIENT = 'client';

    public function __construct(
        private readonly Container $container,
        private readonly Repository $config,
        private readonly AuthFactory $auth,
        private readonly Reentrancy $reentrancy,
        private readonly PackageRegistry $packages,
        private readonly Surface $surface,
        private readonly Correlation $correlation,
    ) {}

    /**
     * The listener for every `Trackable` event. One that is also mapped is
     * left to handleMapped(): the host's map wins.
     */
    public function handleTrackable(Trackable $event): void
    {
        if (! $this->capturing($event) || $this->mapping($event) !== null) {
            return;
        }

        try {
            $user = self::identified($event->trackUser());

            if ($user === null) {
                return;
            }

            $this->write($this->prepare($event->trackAs(), $event->trackProperties(), $user, $event::class), $user);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The listener for each class mapped in `spotlight.events`.
     */
    public function handleMapped(object $event): void
    {
        if (! $this->capturing($event)) {
            return;
        }

        try {
            $mapping = $this->mapping($event);

            if ($mapping === null) {
                return;
            }

            $user = self::identified($this->mappedUser($event));

            if ($user === null) {
                return;
            }

            [$name, $resolver] = $this->entry($event, $mapping);

            $this->write($this->prepare($name, $resolver === null ? [] : $this->resolve($event, $resolver), $user, $event::class), $user);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The listener for each class a package names in its own
     * `{key}.spotlight.events`, while that package's `spotlight` feature is
     * on for the user. The host's map wins, as does `Trackable`.
     *
     * The user is the event's public `actor`, else the signed-in user. A
     * package's `user` is often the person the action was about, such as the
     * one an administrator suspended, so it is never taken for the actor.
     */
    public function handlePackage(object $event): void
    {
        if ($event instanceof Trackable || ! $this->capturing($event) || $this->mapping($event) !== null) {
            return;
        }

        try {
            $package = $this->packages->for($event);
            $mapping = $package === null ? null : (self::packageEvents($package, $this->config)[$event::class] ?? null);

            if ($package === null || $mapping === null) {
                return;
            }

            $actor = get_object_vars($event)['actor'] ?? null;
            $user = self::identified($actor instanceof Authenticatable ? $actor : $this->auth->guard()->user());

            if ($user === null || ! self::tracks($package, $user)) {
                return;
            }

            [$name, $resolver] = $this->entry($event, $mapping);

            $this->write($this->prepare($name, $resolver === null ? PackageEventProperties::of($event) : $this->resolve($event, $resolver), $user, $event::class), $user);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The events a package names for Spotlight, in the shape of
     * `spotlight.events`.
     *
     * @return array<array-key, mixed>
     */
    public static function packageEvents(Package $package, Repository $config): array
    {
        return (array) $config->get($package->configKey('spotlight.events'), []);
    }

    /**
     * Whether the package's events are tracked for the user: its `spotlight`
     * feature, or `{key}.spotlight.enabled` when it declares none.
     */
    private static function tracks(Package $package, Authenticatable $user): bool
    {
        return $package->declares('spotlight')
            ? $package->activeFor('spotlight', $user)
            : $package->flag('spotlight.enabled', true);
    }

    /**
     * Track an event from code (`Spotlight::track()`), for the given user or
     * the signed-in one. Returns the stored event, or the one queued to be
     * stored (not yet saved); null when nothing is tracked: no user,
     * tracking off, over the size limit, or a failure, which is reported.
     *
     * @param  array<array-key, mixed>  $properties
     */
    public function track(string $event, array $properties = [], ?Authenticatable $user = null): ?TrackedEventModel
    {
        if (! $this->enabled() || $this->reentrancy->active()) {
            return null;
        }

        try {
            $user = self::identified($user ?? $this->auth->guard()->user());

            if ($user === null) {
                return null;
            }

            $data = $this->prepare($event, $properties, $user);

            return $this->write($data, $user) ?? self::pending($data);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Track a client event (`POST /track`, `track-spotlight-event-tool`) for
     * the signed-in user who sent it: as track(), with the client's message
     * id as the uuid when it sent one, and `context.source` set to `client`
     * so it can be told apart from a server event of the same name.
     *
     * Unlike track(), a failure is thrown to the caller, which answers the
     * client with it. While tracking is off, or Spotlight is recording or
     * delivering, nothing is stored and the event is returned unsaved.
     * Returns the stored event, or the one queued to be stored (not yet
     * saved).
     *
     * @param  array<array-key, mixed>  $properties
     *
     * @throws PropertiesTooLargeException
     */
    public function client(string $event, array $properties, Authenticatable $user, ?string $uuid = null): TrackedEventModel
    {
        $data = $this->prepare($event, $properties, $user, uuid: $uuid, context: ['source' => self::CLIENT]);

        if (! $this->enabled() || $this->reentrancy->active()) {
            return self::pending($data);
        }

        return $this->write($data, $user) ?? self::pending($data);
    }

    /**
     * Build the record of one event, with no database or network work:
     * redacted properties within the size limit, the user's morph type and
     * key, the context, a new uuid (or the given one) and the time.
     *
     * @param  array<array-key, mixed>  $properties
     * @param  class-string|null  $source  The event class, when there is one.
     * @param  array<string, mixed>  $context  Added to the built context.
     *
     * @throws PropertiesTooLargeException
     */
    private function prepare(string $event, array $properties, Authenticatable $user, ?string $source = null, ?string $uuid = null, array $context = []): RecordTrackedEventData
    {
        $properties = $this->redactor()->redact($properties);
        $bytes = strlen(json_encode($properties, JSON_THROW_ON_ERROR));
        $maxBytes = (int) ($this->config->get('spotlight.limits.max_bytes') ?? 65536);

        if ($bytes > $maxBytes) {
            throw PropertiesTooLargeException::forEvent($event, $bytes, $maxBytes);
        }

        $key = $user->getAuthIdentifier();

        return new RecordTrackedEventData(
            uuid: $uuid ?? (string) Str::uuid7(),
            event: $event,
            properties: $properties,
            userType: $user instanceof Model ? $user->getMorphClass() : $user::class,
            // Callers pass only identified() users, whose key is scalar.
            userKey: is_scalar($key) ? (string) $key : '',
            context: [...$this->context($source), ...$context],
            occurredAt: now()->toImmutable(),
        );
    }

    /**
     * Whether this event may be captured at all: tracking is on, Spotlight is
     * not recording or delivering, and the event is neither ignored nor one
     * of Spotlight's own.
     */
    private function capturing(object $event): bool
    {
        if (! $this->enabled() || $this->reentrancy->active()) {
            return false;
        }

        $owner = $this->packages->for($event);

        if ($owner !== null && $owner === $this->packages->for(Spotlight::class)) {
            return false;
        }

        foreach ((array) $this->config->get('spotlight.ignore', []) as $ignored) {
            if (is_string($ignored) && $event instanceof $ignored) {
                return false;
            }
        }

        return true;
    }

    /**
     * The `tracking` feature. A flag store that fails is reported and reads
     * as off: capture never breaks the host.
     */
    private function enabled(): bool
    {
        return rescue(fn (): bool => $this->packages->get('spotlight')->active('tracking'), false);
    }

    /**
     * The `spotlight.events` entry for the event: its own class first, then
     * the first mapped class or interface it is an instance of.
     */
    private function mapping(object $event): mixed
    {
        $map = (array) $this->config->get('spotlight.events', []);

        if (array_key_exists($event::class, $map)) {
            return $map[$event::class];
        }

        foreach ($map as $class => $entry) {
            if (is_string($class) && $event instanceof $class) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * The mapped name and properties resolver, from `'Name'` or
     * `['as' => 'Name', 'properties' => Resolver::class|[Class::class, 'method']]`.
     *
     * @return array{0: string, 1: string|array{0: string, 1: string}|null}
     */
    private function entry(object $event, mixed $mapping): array
    {
        if (is_string($mapping) && $mapping !== '') {
            return [$mapping, null];
        }

        if (! is_array($mapping) || ! is_string($mapping['as'] ?? null) || $mapping['as'] === '') {
            throw InvalidEventMapException::forEvent($event::class, 'name it with a string, or an array with an `as` name.');
        }

        $resolver = $mapping['properties'] ?? null;

        if ($resolver === null || (is_string($resolver) && $resolver !== '')) {
            return [$mapping['as'], $resolver];
        }

        if (is_array($resolver) && array_is_list($resolver) && count($resolver) === 2 && is_string($resolver[0]) && is_string($resolver[1])) {
            return [$mapping['as'], [$resolver[0], $resolver[1]]];
        }

        throw InvalidEventMapException::forEvent($event::class, '`properties` must be an invokable class or a [class, method] pair; closures are not supported, since they break config:cache.');
    }

    /**
     * The mapped event's properties, from its resolver.
     *
     * @param  string|array{0: string, 1: string}  $resolver
     * @return array<array-key, mixed>
     */
    private function resolve(object $event, string|array $resolver): array
    {
        [$class, $method] = is_string($resolver) ? [$resolver, '__invoke'] : $resolver;

        $instance = $this->container->make($class);

        if (! is_object($instance) || ! is_callable([$instance, $method])) {
            throw InvalidEventMapException::forEvent($event::class, "its properties resolver [{$class}@{$method}] cannot be called.");
        }

        $properties = $instance->{$method}($event);

        if (! is_array($properties)) {
            throw InvalidEventMapException::forEvent($event::class, "its properties resolver [{$class}@{$method}] did not return an array.");
        }

        return $properties;
    }

    /**
     * The event's public `user` when it holds one, else the signed-in user.
     */
    private function mappedUser(object $event): ?Authenticatable
    {
        $user = get_object_vars($event)['user'] ?? null;

        return $user instanceof Authenticatable ? $user : $this->auth->guard()->user();
    }

    /**
     * Where the event came from. The session id and the ip are kept only as
     * HMACs keyed by the app key (D-014, D-029), never raw; they, and the
     * package, are left out when there is none or no app key to hash with.
     *
     * @param  class-string|null  $source
     * @return array<string, mixed>
     */
    private function context(?string $source): array
    {
        $request = $this->surface->request();
        $appKey = $this->config->get('app.key');
        $appKey = is_string($appKey) && $appKey !== '' ? $appKey : null;

        $context = [
            'surface' => $this->surface->current(),
            'correlation_id' => $this->correlation->id(),
        ];

        $sessionId = $request?->hasSession() === true ? $request->session()->getId() : null;

        if ($sessionId !== null && $sessionId !== '' && $appKey !== null) {
            $context['session_id'] = IpHash::make($sessionId, $appKey);
        }

        $context['user_agent'] = $request?->userAgent();

        $ip = $request?->ip();

        if (filter_var($this->config->get('spotlight.context.hash_ip', false), FILTER_VALIDATE_BOOLEAN) && is_string($ip) && $appKey !== null) {
            $context['ip'] = IpHash::make($ip, $appKey);
        }

        if ($source !== null) {
            $package = $this->packages->for($source);

            if ($package !== null) {
                $context['package'] = $package->key;
            }

            $context['source_event'] = $source;
        }

        return $context;
    }

    private function redactor(): Redactor
    {
        return new Redactor(
            array_values(array_filter((array) $this->config->get('spotlight.redact', []), is_string(...))),
            (int) ($this->config->get('spotlight.client.max_depth') ?? 5),
        );
    }

    /**
     * Write the record once any open transaction commits: inline with
     * `spotlight.queue.sync`, else through the queue, or to the fake while
     * `Spotlight::fake()` is on. Returns the stored event when it was
     * written inline right away.
     */
    private function write(RecordTrackedEventData $data, Authenticatable $user): ?TrackedEventModel
    {
        $stored = null;

        $this->afterCommit(function () use ($data, $user, &$stored): void {
            if ($this->container->bound(SpotlightFake::class)) {
                $this->container->make(SpotlightFake::class)->record($data, $user);

                return;
            }

            if (filter_var($this->config->get('spotlight.queue.sync', false), FILTER_VALIDATE_BOOLEAN)) {
                $stored = $this->container->make(RecordTrackedEventAction::class)->execute($data);

                return;
            }

            $this->container->make(Dispatcher::class)->dispatch(new RecordTrackedEventJob($data));
        });

        return $stored instanceof TrackedEventModel ? $stored : null;
    }

    /**
     * Run the write now when no transaction is open; otherwise once the
     * outermost one commits, and never if it rolls back. A deferred write
     * that throws is reported there, so it cannot fail the host's commit.
     */
    private function afterCommit(Closure $write): void
    {
        $transactions = $this->container->bound('db.transactions') ? $this->container->make('db.transactions') : null;

        if (! $transactions instanceof DatabaseTransactionsManager || $transactions->callbackApplicableTransactions()->isEmpty()) {
            $write();

            return;
        }

        $transactions->addCallback(function () use ($write): void {
            try {
                $write();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * The user, when they can be tracked: one with a stored identity. A
     * guest, or a user not yet saved, is no user at all.
     */
    private static function identified(?Authenticatable $user): ?Authenticatable
    {
        $key = $user?->getAuthIdentifier();

        return is_scalar($key) && $key !== '' ? $user : null;
    }

    /**
     * The event as it will be stored, not yet saved.
     */
    private static function pending(RecordTrackedEventData $data): TrackedEventModel
    {
        return (new TrackedEventModel)->forceFill([
            'uuid' => $data->uuid,
            'user_type' => $data->userType,
            'user_id' => $data->userKey,
            'event' => $data->event,
            'properties' => $data->properties,
            'context' => $data->context,
            'occurred_at' => $data->occurredAt,
        ]);
    }
}
