<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

/**
 * A `Trackable` event under Spotlight's own namespace, owned by no host
 * fixture package: Spotlight never tracks its own events, even one that
 * asks to be.
 */
final class OwnTrackableEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        public ?Authenticatable $user = null,
    ) {}
}
