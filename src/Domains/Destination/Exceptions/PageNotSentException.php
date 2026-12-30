<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Exceptions;

use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * A page of tracked events the destination's transport did not deliver.
 *
 * Thrown once Impex has tried the page `spotlight.delivery.tries` times, or
 * the destination refused it, and no other page of the run is on its way. It
 * fails the delivery run, which leaves the destination's cursor where it
 * was. The message names the ledger message that holds the details; it never
 * quotes the transport's error, which a custom transport may not have
 * scrubbed of its credentials.
 */
final class PageNotSentException extends SpotlightException
{
    protected int $status = 502;

    private function __construct(
        string $message,
        public readonly string $destination,
        public readonly int $fromId,
        public readonly int $toId,
        public readonly ?int $statusCode,
    ) {
        parent::__construct($message);
    }

    /**
     * The page a ledger message carried, whose bounds its key ends with.
     */
    public static function forMessage(string $destination, MessageModel $page): self
    {
        [$fromId, $toId] = preg_match('/(\d+)-(\d+)$/', (string) $page->idempotency_key, $bounds) === 1
            ? [(int) $bounds[1], (int) $bounds[2]]
            : [0, 0];

        $status = $page->status_code === null ? '' : " (status {$page->status_code})";

        return new self(
            "The page [{$fromId}-{$toId}] was not delivered to the Spotlight destination [{$destination}]{$status}; see the Impex ledger message [{$page->getKey()}].",
            $destination,
            $fromId,
            $toId,
            $page->status_code,
        );
    }
}
