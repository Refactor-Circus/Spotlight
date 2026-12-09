<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

/**
 * A host package's event that opts in with `Trackable` and `TracksEvent`:
 * tracked as "Product Viewed", for its `user` (else the signed-in user),
 * with the properties it was given.
 */
final class ProductViewedEvent implements Trackable
{
    use TracksEvent;

    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(
        public ?Authenticatable $user = null,
        public array $properties = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function trackProperties(): array
    {
        return $this->properties;
    }
}
