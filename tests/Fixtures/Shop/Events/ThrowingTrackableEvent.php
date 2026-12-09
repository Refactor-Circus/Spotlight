<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RuntimeException;

/**
 * A `Trackable` event whose properties cannot be built: capture must report
 * the failure and leave the dispatching code alone.
 */
final class ThrowingTrackableEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        public ?Authenticatable $user = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function trackProperties(): array
    {
        throw new RuntimeException('The shop could not describe this event.');
    }
}
