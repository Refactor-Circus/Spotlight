<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Marks an event for product analytics. An analytics package (Spotlight)
 * listens for it and records it; without one, nothing listens and the event
 * costs nothing more. It extends nothing, so any event class can add it, and
 * Concerns\TracksEvent implements every method.
 */
interface Trackable
{
    /**
     * The event's name in analytics, such as an Enums\TrackedEventName value.
     */
    public function trackAs(): string;

    /**
     * The properties recorded with the event.
     *
     * @return array<string, mixed>
     */
    public function trackProperties(): array;

    /**
     * The user the event is recorded for, or null for none.
     */
    public function trackUser(): ?Authenticatable;
}
