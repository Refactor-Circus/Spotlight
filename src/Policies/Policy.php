<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;

/**
 * Shared checks for Spotlight's bundled policies.
 *
 * Policies are registered from `spotlight.policies`, so an application swaps
 * one by pointing its model at another class there. The bundled policies
 * answer with Spotlight's permissions (`spotlight.events.view`,
 * `spotlight.destinations.view`, `spotlight.users.forget`) through
 * Keystone's bound `Permissions`: the role store when one is installed, the
 * Gate otherwise. No role holds any of them by default, since stored
 * properties may hold personal data.
 */
abstract class Policy extends KeystonePolicy
{
    /**
     * Whether the user holds the permission. A guest holds none.
     */
    protected function holds(?Authenticatable $user, string $permission): bool
    {
        return $user !== null && $this->allowsAbility($user, $permission);
    }
}
