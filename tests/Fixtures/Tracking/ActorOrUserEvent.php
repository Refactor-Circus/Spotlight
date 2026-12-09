<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Tracking;

use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

/**
 * Public `mixed` `actor` and `user` properties, so a test can put an
 * Authenticatable, null or anything else in either.
 */
final class ActorOrUserEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        public mixed $actor = null,
        public mixed $user = null,
    ) {}
}
