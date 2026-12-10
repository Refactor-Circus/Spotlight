<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions;

use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * An event's properties are over `spotlight.limits.max_bytes`, JSON-encoded
 * after redaction (D-018). The event is dropped, never truncated, and this
 * is reported so the host can see what was lost.
 */
final class PropertiesTooLargeException extends SpotlightException
{
    protected int $status = 413;

    private function __construct(
        string $message,
        public readonly string $event,
        public readonly int $bytes,
        public readonly int $maxBytes,
    ) {
        parent::__construct($message);
    }

    public static function forEvent(string $event, int $bytes, int $maxBytes): self
    {
        return new self(
            "The properties of the tracked event [{$event}] are {$bytes} bytes, over the {$maxBytes} allowed by spotlight.limits.max_bytes; the event was not stored.",
            $event,
            $bytes,
            $maxBytes,
        );
    }
}
