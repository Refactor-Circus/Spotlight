<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Exceptions;

use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * Thrown when a destination could not be asked a second time to forget a
 * user whose events were on their way when they were forgotten. Impex tries
 * again; when it gives up, run `spotlight:forget` for the user once more.
 */
final class UserNotForgottenException extends SpotlightException
{
    public static function unavailable(string $destination): self
    {
        return new self("The Spotlight destination [{$destination}] cannot be asked to forget users now: its channel is paused, missing or not configured to.");
    }

    public static function refused(string $destination, ?string $messageId): self
    {
        return new self("The Spotlight destination [{$destination}] did not forget a user whose events were on their way; see the Impex ledger message [{$messageId}].");
    }
}
