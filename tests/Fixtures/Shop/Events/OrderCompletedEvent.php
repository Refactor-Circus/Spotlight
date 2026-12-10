<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Enums\TrackedEventName;

/**
 * A checkout's order event, named with Keystone's `TrackedEventName` and
 * recorded for its `actor`.
 */
final class OrderCompletedEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        public Authenticatable $actor,
        public string $orderId,
        public int $total,
    ) {}

    public function trackAs(): string
    {
        return TrackedEventName::OrderCompleted->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function trackProperties(): array
    {
        return ['order_id' => $this->orderId, 'total' => $this->total, 'currency' => 'USD'];
    }
}
