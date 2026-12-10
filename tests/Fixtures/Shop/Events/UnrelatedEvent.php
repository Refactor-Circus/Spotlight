<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * An event Spotlight has no business with: neither `Trackable` nor mapped.
 */
final class UnrelatedEvent
{
    public function __construct(
        public ?Authenticatable $user = null,
    ) {}
}
