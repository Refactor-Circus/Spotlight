<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Exceptions;

use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * A tracked event over the largest a destination accepts (Segment: 32 KB).
 * It is skipped and reported, never thrown, so the rest of its page is
 * still delivered.
 */
final class EventTooLargeException extends SpotlightException
{
    protected int $status = 413;

    private function __construct(
        string $message,
        public readonly string $destination,
        public readonly string $uuid,
        public readonly int $bytes,
        public readonly int $maxBytes,
    ) {
        parent::__construct($message);
    }

    public static function forEvent(string $destination, string $uuid, int $bytes, int $maxBytes): self
    {
        return new self(
            "The tracked event [{$uuid}] is {$bytes} bytes, over the {$maxBytes} the destination [{$destination}] accepts; it was not sent there.",
            $destination,
            $uuid,
            $bytes,
            $maxBytes,
        );
    }
}
