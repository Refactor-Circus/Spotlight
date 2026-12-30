<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Data;

/**
 * What came of asking one destination to forget a user: whether it agreed,
 * and the ledger message that holds the request.
 */
final class ForgetResult
{
    /**
     * @param  array<array-key, mixed>|null  $error  why it did not, with a
     *                                               `message`; never a secret
     */
    private function __construct(
        public private(set) bool $forgotten,
        public private(set) ?string $messageId,
        public private(set) ?int $statusCode,
        public private(set) ?array $error,
    ) {}

    /**
     * The destination agreed to forget the user.
     */
    public static function forgotten(?string $messageId = null, ?int $statusCode = null): self
    {
        return new self(true, $messageId, $statusCode, null);
    }

    /**
     * The destination refused, or could not be asked.
     *
     * @param  array<array-key, mixed>|string  $error
     */
    public static function failed(array|string $error, ?string $messageId = null, ?int $statusCode = null): self
    {
        return new self(false, $messageId, $statusCode, is_string($error) ? ['message' => $error] : $error);
    }
}
