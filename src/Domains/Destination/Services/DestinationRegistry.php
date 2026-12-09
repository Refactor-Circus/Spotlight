<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\ElasticsearchFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\LogFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\SegmentFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Support\EventFilter;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;

/**
 * The destinations in `spotlight.destinations`, and the formatter for each
 * driver.
 *
 * Each destination is an Impex outbound channel, `spotlight.{name}`, whose
 * transport is the one registered with Impex under the destination's
 * driver. registerChannels() merges those channels into `impex.channels`
 * when the domain boots, so `config:cache` keeps them; a channel of the
 * same name the host already defines there is left alone, and one stored in
 * Impex at runtime wins over both, as Impex resolves channels.
 *
 * Nothing here throws while Spotlight boots or records: a destination with
 * an unknown driver fails only when it is resolved, by its delivery run or
 * the replay or forget command, so it cannot stop tracking or the other
 * destinations. Bound as a singleton: extend() registrations last for the
 * process.
 */
final class DestinationRegistry
{
    /**
     * The prefix of every destination's Impex channel name.
     */
    public const string CHANNEL_PREFIX = 'spotlight.';

    /**
     * Driver keys that are secrets: they go in the channel's credentials,
     * which Impex never shows, never in its options, which it does.
     *
     * @var list<string>
     */
    public const array SECRET_KEYS = ['write_key', 'regulations_token'];

    /**
     * Spotlight's own keys of a destination, which are not channel options.
     *
     * @var list<string>
     */
    private const array DESTINATION_KEYS = ['driver', 'events', 'schedule', 'batch_size'];

    private const string DEFAULT_SCHEDULE = '* * * * *';

    private const int DEFAULT_BATCH_SIZE = 100;

    /**
     * The formatter for each driver.
     *
     * @var array<string, class-string>
     */
    private array $formatters = [
        'segment' => SegmentFormatter::class,
        'elasticsearch' => ElasticsearchFormatter::class,
        'log' => LogFormatter::class,
    ];

    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
    ) {}

    /**
     * Register a formatter for a driver; a destination whose `driver` is
     * that name uses it, with the transport registered with
     * `Impex::transports()->extend()` under the same name.
     *
     * @param  class-string<Destination>  $formatter
     */
    public function extend(string $driver, string $formatter): void
    {
        $this->formatters[$driver] = $formatter;
    }

    /**
     * Whether a formatter is registered for the driver.
     */
    public function hasDriver(string $driver): bool
    {
        return isset($this->formatters[$driver]);
    }

    /**
     * The configured destinations' names, in config order.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->entries());
    }

    public function has(string $name): bool
    {
        return isset($this->entries()[$name]);
    }

    /**
     * The name of the destination's Impex channel.
     */
    public function channel(string $name): string
    {
        return self::CHANNEL_PREFIX.$name;
    }

    /**
     * The destination's driver, or null when it names none.
     */
    public function driver(string $name): ?string
    {
        $driver = $this->entries()[$name]['driver'] ?? null;

        return is_string($driver) && $driver !== '' ? $driver : null;
    }

    /**
     * Which events the destination receives; every event when it names no
     * `events` filter.
     */
    public function filter(string $name): EventFilter
    {
        return EventFilter::from($this->entries()[$name]['events'] ?? null);
    }

    /**
     * The destination's delivery schedule, a cron expression; every minute
     * by default.
     */
    public function schedule(string $name): string
    {
        $schedule = $this->entries()[$name]['schedule'] ?? null;

        return is_string($schedule) && trim($schedule) !== '' ? $schedule : self::DEFAULT_SCHEDULE;
    }

    /**
     * The most events in one page sent to the destination.
     */
    public function batchSize(string $name): int
    {
        $size = $this->entries()[$name]['batch_size'] ?? null;

        return is_numeric($size) && (int) $size > 0 ? (int) $size : self::DEFAULT_BATCH_SIZE;
    }

    /**
     * The destination's formatter, made for it with its name and non-secret
     * options.
     *
     * @throws UnknownDestinationException when no destination of that name is
     *                                     configured, or its driver has no
     *                                     formatter
     */
    public function resolve(string $name): Destination
    {
        $entry = $this->entries()[$name] ?? throw UnknownDestinationException::forDestination($name);
        $driver = $this->driver($name) ?? '';
        $formatter = $this->formatters[$driver] ?? throw UnknownDestinationException::forDestination($name, $driver);

        $made = $this->container->make($formatter, ['destination' => $name, 'options' => $this->options($entry)]);

        if (! $made instanceof Destination) {
            throw UnknownDestinationException::forDestination($name, $driver);
        }

        return $made;
    }

    /**
     * Each destination as an Impex channel definition, keyed by channel
     * name, as `impex.channels` holds it.
     *
     * @return array<string, array<string, mixed>>
     */
    public function channels(): array
    {
        $policy = $this->config->get('spotlight.delivery.body_policy', 'failures');
        $channels = [];

        foreach ($this->entries() as $name => $entry) {
            $channels[$this->channel($name)] = [
                'direction' => 'outbound',
                'transport' => $this->driver($name) ?? '',
                'body_policy' => is_string($policy) && $policy !== '' ? $policy : 'failures',
                'options' => $this->options($entry),
                'credentials' => $this->credentials($entry),
            ];
        }

        return $channels;
    }

    /**
     * Merge the destinations' channels into `impex.channels`, leaving any
     * channel of the same name already there alone.
     */
    public function registerChannels(): void
    {
        $existing = $this->config->get('impex.channels', []);
        $existing = is_array($existing) ? $existing : [];

        $this->config->set('impex.channels', [...$this->channels(), ...$existing]);
    }

    /**
     * The well-formed entries of `spotlight.destinations`, by name.
     *
     * @return array<string, array<string, mixed>>
     */
    private function entries(): array
    {
        $configured = $this->config->get('spotlight.destinations', []);
        $entries = [];

        foreach (is_array($configured) ? $configured : [] as $name => $entry) {
            if (is_string($name) && $name !== '' && is_array($entry)) {
                /** @var array<string, mixed> $entry */
                $entries[$name] = $entry;
            }
        }

        return $entries;
    }

    /**
     * Every driver key that is not a secret, with a value.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function options(array $entry): array
    {
        return array_filter(
            $entry,
            fn (mixed $value, string $key): bool => $value !== null
                && ! in_array($key, self::DESTINATION_KEYS, true)
                && ! in_array($key, self::SECRET_KEYS, true),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * The secret driver keys that are set.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function credentials(array $entry): array
    {
        $credentials = [];

        foreach (self::SECRET_KEYS as $key) {
            if (($entry[$key] ?? null) !== null && $entry[$key] !== '') {
                $credentials[$key] = $entry[$key];
            }
        }

        return $credentials;
    }
}
