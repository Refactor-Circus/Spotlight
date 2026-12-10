<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Testing;

use BackedEnum;
use Illuminate\Contracts\Auth\Authenticatable;
use PHPUnit\Framework\Assert;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;

/**
 * Spotlight for a host's tests, from `Spotlight::fake()`.
 *
 * While it is bound, nothing is stored, queued, delivered or sent: no row,
 * no job, no Impex run, no request. Everything before the write still runs
 * as it does for real, against config: the user is resolved (a guest is
 * not tracked), properties are redacted, the size limit drops an event that
 * is too large, and ignored events, Spotlight's own and `spotlight.enabled`
 * are respected. Each event that would have been stored is kept here with
 * the destinations whose `events` filter it matches.
 */
final class SpotlightFake
{
    /**
     * What would have been stored, in order.
     *
     * @var list<array{event: string, properties: array<array-key, mixed>, user: Authenticatable, destinations: list<string>}>
     */
    private array $tracked = [];

    public function __construct(
        private readonly DestinationRegistry $destinations,
    ) {}

    /**
     * Keep an event instead of writing it. Called by Spotlight's capture
     * once the event is ready to store; not for a host to call.
     *
     * @internal
     */
    public function record(RecordTrackedEventData $data, Authenticatable $user): void
    {
        $this->tracked[] = [
            'event' => $data->event,
            'properties' => $data->properties,
            'user' => $user,
            'destinations' => array_values(array_filter(
                $this->destinations->names(),
                fn (string $destination): bool => $this->destinations->filter($destination)->matches($data->event),
            )),
        ];
    }

    /**
     * The events that would have been stored, optionally only those of one
     * name that pass the callback, which receives the name, the redacted
     * properties and the user.
     *
     * @param  (callable(string, array<array-key, mixed>, Authenticatable): bool)|null  $callback
     * @return list<array{event: string, properties: array<array-key, mixed>, user: Authenticatable, destinations: list<string>}>
     */
    public function tracked(string|BackedEnum|null $event = null, ?callable $callback = null): array
    {
        $name = $event === null ? null : self::name($event);

        return array_values(array_filter(
            $this->tracked,
            fn (array $tracked): bool => ($name === null || $tracked['event'] === $name)
                && ($callback === null || $callback($tracked['event'], $tracked['properties'], $tracked['user']) === true),
        ));
    }

    /**
     * Each (destination, event) pair that would have been delivered, in
     * order: one per destination whose `events` filter the event matches.
     *
     * @return list<array{destination: string, event: string}>
     */
    public function sent(): array
    {
        $sent = [];

        foreach ($this->tracked as $tracked) {
            foreach ($tracked['destinations'] as $destination) {
                $sent[] = ['destination' => $destination, 'event' => $tracked['event']];
            }
        }

        return $sent;
    }

    /**
     * Assert an event of that name was tracked, and that at least one passes
     * the callback when one is given.
     *
     * @param  (callable(string, array<array-key, mixed>, Authenticatable): bool)|null  $callback
     */
    public function assertTracked(string|BackedEnum $event, ?callable $callback = null): void
    {
        $name = self::name($event);

        Assert::assertNotEmpty(
            $this->tracked($name, $callback),
            $callback === null
                ? "The expected [{$name}] event was not tracked."
                : "The expected [{$name}] event was not tracked with the expected properties or user.",
        );
    }

    /**
     * Assert no event of that name was tracked, or none that passes the
     * callback when one is given.
     *
     * @param  (callable(string, array<array-key, mixed>, Authenticatable): bool)|null  $callback
     */
    public function assertNotTracked(string|BackedEnum $event, ?callable $callback = null): void
    {
        $name = self::name($event);

        Assert::assertEmpty(
            $this->tracked($name, $callback),
            "The unexpected [{$name}] event was tracked.",
        );
    }

    /**
     * Assert no event at all was tracked.
     */
    public function assertNothingTracked(): void
    {
        $names = array_column($this->tracked, 'event');
        $count = count($names);

        Assert::assertSame(
            0,
            $count,
            sprintf('%d unexpected %s tracked: [%s].', $count, $count === 1 ? 'event was' : 'events were', implode('], [', $names)),
        );
    }

    /**
     * Assert an event of that name would have been delivered to the
     * destination: it was tracked and the destination's `events` filter
     * matches it.
     */
    public function assertSentTo(string $destination, string|BackedEnum $event): void
    {
        $name = self::name($event);

        Assert::assertContains(
            ['destination' => $destination, 'event' => $name],
            $this->sent(),
            "The [{$name}] event was not sent to the [{$destination}] destination.",
        );
    }

    /**
     * An event name as it is stored: a BackedEnum by its value.
     */
    private static function name(string|BackedEnum $event): string
    {
        return $event instanceof BackedEnum ? (string) $event->value : $event;
    }
}
