<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions;

use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * A `spotlight.events` entry Spotlight cannot use: it has no name, or its
 * properties resolver is not an invokable class or a [class, method] pair
 * (closures break `config:cache`), or the resolver returned no array.
 *
 * Reported when the mapped event is dispatched, which stores nothing; never
 * thrown into the code that dispatched it.
 */
final class InvalidEventMapException extends SpotlightException
{
    private function __construct(
        string $message,
        public readonly string $eventClass,
    ) {
        parent::__construct($message);
    }

    public static function forEvent(string $eventClass, string $reason): self
    {
        return new self("The spotlight.events entry for [{$eventClass}] cannot be used: {$reason}", $eventClass);
    }
}
