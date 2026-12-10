<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Policies\Policy;

/**
 * The bundled tracked event policy.
 *
 * Reading asks for `spotlight.events.view` and forgetting a user for
 * `spotlight.users.forget`, of the role store or the Gate. Stored properties
 * may hold personal data, so a user without the permission may not read
 * even their own events. Point `spotlight.policies` at another class to
 * change it.
 */
class TrackedEventPolicy extends Policy
{
    public const string VIEW = 'spotlight.events.view';

    public const string FORGET = 'spotlight.users.forget';

    public function viewAny(Authenticatable $user): bool
    {
        return $this->holds($user, self::VIEW);
    }

    public function view(Authenticatable $user, TrackedEventModel $event): bool
    {
        return $this->holds($user, self::VIEW);
    }

    /**
     * Delete a user's tracked events and ask each destination to forget
     * them.
     */
    public function forget(Authenticatable $user): bool
    {
        return $this->holds($user, self::FORGET);
    }
}
