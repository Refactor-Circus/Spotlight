<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Exceptions;

use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * A page of tracked events the destination's transport did not deliver.
 *
 * Thrown by the page action so Impex retries the page, up to
 * `spotlight.delivery.tries`, and then fails the run, which leaves the
 * destination's cursor where it was. The message names the ledger message
 * that holds the details; it never quotes the transport's error, which a
 * custom transport may not have scrubbed of its credentials.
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

    public static function forPage(string $destination, int $fromId, int $toId, Receipt $receipt): self
    {
        $status = $receipt->statusCode === null ? '' : " (status {$receipt->statusCode})";

        return new self(
            "The page [{$fromId}-{$toId}] was not delivered to the Spotlight destination [{$destination}]{$status}; see the Impex ledger message [{$receipt->messageId}].",
            $destination,
            $fromId,
            $toId,
            $receipt->statusCode,
        );
    }
}
