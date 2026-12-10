<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Tracking;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

/**
 * Typed promoted properties: built without its constructor, both stay
 * uninitialized until set.
 */
final class PromotedActorEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        public Authenticatable $actor,
        public Authenticatable $user,
    ) {}
}
