<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events;

use RefactorCircus\Spotlight\Tests\Fixtures\Shop\SuspensionKind;
use Workbench\App\Models\User;

/**
 * An event a package names for Spotlight. Its `user` is the person acted on,
 * and its `actor` the one who acted.
 */
final class AccountSuspendedActionEvent
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function __construct(
        public User $user,
        public ?User $actor = null,
        public SuspensionKind $kind = SuspensionKind::Temporary,
        public int $days = 7,
        public bool $notifyOwner = true,
        public string $reason = 'typed-by-a-person',
        public array $input = ['email' => 'typed@example.com'],
    ) {}
}
