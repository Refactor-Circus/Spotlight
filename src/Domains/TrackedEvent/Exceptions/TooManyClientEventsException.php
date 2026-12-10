<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions;

use RefactorCircus\Spotlight\Exceptions\SpotlightException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user tracked more client events than `spotlight.client.rate_limit`
 * allows in its window: a 429 with `Retry-After` over HTTP, a tool error
 * over MCP.
 */
final class TooManyClientEventsException extends SpotlightException
{
    protected int $status = 429;

    private function __construct(
        string $message,
        public readonly int $retryAfter,
    ) {
        parent::__construct($message);
    }

    public static function retryAfter(int $seconds): self
    {
        $seconds = max(1, $seconds);

        return new self("Too many events tracked; try again in {$seconds} seconds.", $seconds);
    }

    public function render(): Response
    {
        $response = parent::render();

        $response->headers->set('Retry-After', (string) $this->retryAfter);

        return $response;
    }
}
