<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight;

use BackedEnum;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ForgetUserAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Services\EventCapture;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Testing\SpotlightFake;

/**
 * Spotlight's public API and the `Spotlight` facade's target, bound as a
 * singleton.
 *
 * It stays thin: each method reads config and hands the work to the domain
 * that owns it (recording to the TrackedEvent domain, destinations and
 * delivery to the Destination domain). Every public method has a matching
 * `@method` line on the facade.
 */
final class Spotlight
{
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * Track an event from code, for the given user or else the signed-in
     * one, with the same redaction, size limit and context as a dispatched
     * event. A BackedEnum name, such as Keystone's `TrackedEventName`, is
     * stored as its value.
     *
     * Returns the stored event, or the one queued to be stored (not yet
     * saved), or null when nothing is tracked: no user, tracking off, over
     * the size limit, or a failure, which is reported, never thrown.
     *
     * @param  array<string, mixed>  $properties
     */
    public function track(string|BackedEnum $event, array $properties = [], ?Authenticatable $user = null): ?TrackedEventModel
    {
        $name = $event instanceof BackedEnum ? (string) $event->value : $event;

        // Resolved per call: the capture reads the current request's state.
        return $this->container->make(EventCapture::class)->track($name, $properties, $user);
    }

    /**
     * Register a formatter for a destination driver. A destination whose
     * `driver` is that name formats its pages with it and sends them with
     * the transport registered with `Impex::transports()->extend()` under
     * the same name. Lasts for the process.
     *
     * `$secretKeys` names the driver's destination keys that are secrets,
     * such as an `api_key` (D-028): like `write_key` and the keys in
     * `spotlight.delivery.secret_keys`, they go in the Impex channel's
     * credentials, which Impex never shows, never in its options.
     *
     * @param  class-string<Destination>  $formatter
     * @param  array<int, string>  $secretKeys
     */
    public function extend(string $driver, string $formatter, array $secretKeys = []): void
    {
        $this->container->make(DestinationRegistry::class)->extend($driver, $formatter, $secretKeys);
    }

    /**
     * The destination registry: the configured destinations, their Impex
     * channels, filters and schedules, and the registered drivers. The same
     * singleton the delivery flow and the commands read.
     */
    public function destinations(): DestinationRegistry
    {
        return $this->container->make(DestinationRegistry::class);
    }

    /**
     * Forget a user (D-017, D-026): delete every tracked event they did and
     * ask each destination that can to forget them, as `spotlight:forget`
     * does. The user is named by the morph type and key their events store,
     * so it works after the user row is gone.
     *
     * @throws ValidationException when the type or key is empty or too long
     * @throws UnknownDestinationException before anything is deleted
     */
    public function forget(string $userType, int|string $userId): ForgottenUser
    {
        return $this->container->make(ForgetUserAction::class)->execute(ForgetUserData::from([
            'user_type' => $userType,
            'user_id' => (string) $userId,
        ]));
    }

    /**
     * Fake Spotlight for a test: from now on nothing is stored, queued,
     * delivered or sent, while the user resolution, redaction, size limit
     * and destination filters still run. Assert on the fake it returns
     * (`assertTracked()`, `assertNotTracked()`, `assertNothingTracked()`,
     * `assertSentTo()`). Each call starts a fresh, empty fake.
     */
    public function fake(): SpotlightFake
    {
        $fake = new SpotlightFake($this->container->make(DestinationRegistry::class));

        $this->container->instance(SpotlightFake::class, $fake);

        return $fake;
    }
}
