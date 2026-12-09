<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Policies\Policy;

/**
 * The bundled destination policy: listing destinations and how far each
 * has been delivered asks for `spotlight.destinations.view`, of the role
 * store or the Gate. Point `spotlight.policies` at another class to change
 * it.
 */
class DestinationPolicy extends Policy
{
    public const string VIEW = 'spotlight.destinations.view';

    public function viewAny(Authenticatable $user): bool
    {
        return $this->holds($user, self::VIEW);
    }

    public function view(Authenticatable $user, DestinationCursorModel $cursor): bool
    {
        return $this->holds($user, self::VIEW);
    }
}
