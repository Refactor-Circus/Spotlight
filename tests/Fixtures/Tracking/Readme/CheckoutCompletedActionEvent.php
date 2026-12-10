<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Tracking\Readme;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Enums\TrackedEventName;

final readonly class CheckoutCompletedActionEvent implements ActionFinishedEvent, Trackable
{
    use TracksEvent;

    public function __construct(
        public string $orderId,
        public float $total,
        public string $currency,
        public ?Authenticatable $actor = null,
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
        return ['order_id' => $this->orderId, 'total' => $this->total, 'currency' => $this->currency];
    }
}
