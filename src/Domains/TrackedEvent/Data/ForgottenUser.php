<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Data;

/**
 * What ForgetUserAction did for one user: how many of their tracked events
 * it deleted, and what each destination answered, by destination name in
 * config order.
 *
 * A destination is `forgotten` when its transport accepted the request,
 * `failed` when the request was refused or did not get through (see the
 * Impex ledger on its channel), and `not supported` when its transport
 * cannot forget users, or is not configured to.
 */
final class ForgottenUser
{
    public const string FORGOTTEN = 'forgotten';

    public const string FAILED = 'failed';

    public const string NOT_SUPPORTED = 'not supported';

    /**
     * @param  array<string, string>  $destinations  each destination's outcome
     */
    public function __construct(
        public private(set) string $userType,
        public private(set) string $userId,
        public private(set) int $deleted,
        public private(set) array $destinations,
    ) {}

    /**
     * The destinations that failed to forget the user.
     *
     * @return list<string>
     */
    public function failed(): array
    {
        return $this->with(self::FAILED);
    }

    /**
     * The destinations that cannot forget users.
     *
     * @return list<string>
     */
    public function unsupported(): array
    {
        return $this->with(self::NOT_SUPPORTED);
    }

    /**
     * @return list<string>
     */
    private function with(string $outcome): array
    {
        return array_keys(array_filter($this->destinations, fn (string $value): bool => $value === $outcome));
    }
}
