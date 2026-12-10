<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Exceptions;

/**
 * A destination that cannot be resolved: none of that name is configured,
 * or its driver is not registered.
 *
 * Thrown only when a destination is resolved (by its delivery run, the
 * replay command or the forget command), never while Spotlight boots or
 * records, so one bad entry in `spotlight.destinations` cannot stop
 * tracking or the other destinations.
 */
final class UnknownDestinationException extends SpotlightException
{
    protected int $status = 404;

    private function __construct(
        string $message,
        public readonly string $destination,
        public readonly ?string $driver,
    ) {
        parent::__construct($message);
    }

    /**
     * The destination is not configured or, given its driver, that driver
     * is not registered.
     */
    public static function forDestination(string $destination, ?string $driver = null): self
    {
        if ($driver === null) {
            return new self("Spotlight has no destination [{$destination}].", $destination, null);
        }

        return new self(
            "The Spotlight destination [{$destination}] uses the driver [{$driver}], which is not registered. Register it with Spotlight::extend() or use segment, elasticsearch or log.",
            $destination,
            $driver,
        );
    }
}
