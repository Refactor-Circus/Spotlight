<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions;

use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * A client event's request is over `spotlight.client.max_bytes`. It is
 * refused before it is validated: a 413 over HTTP, a tool error over MCP.
 */
final class ClientEventTooLargeException extends SpotlightException
{
    protected int $status = 413;

    private function __construct(
        string $message,
        public readonly int $bytes,
        public readonly int $maxBytes,
    ) {
        parent::__construct($message);
    }

    public static function forBytes(int $bytes, int $maxBytes): self
    {
        return new self(
            "The event is {$bytes} bytes, over the {$maxBytes} allowed by spotlight.client.max_bytes; it was not tracked.",
            $bytes,
            $maxBytes,
        );
    }
}
