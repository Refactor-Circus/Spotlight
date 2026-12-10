<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use ReflectionObject;

/**
 * Implements Contracts\Trackable from the event itself. Override any method
 * whose derived answer is wrong; trackAs() may return a
 * Enums\TrackedEventName value, such as
 * `return TrackedEventName::OrderCompleted->value;`.
 */
trait TracksEvent
{
    /**
     * The class basename without one trailing `ActionEvent` or `Event`
     * suffix, headlined: CheckoutCompletedActionEvent is "Checkout
     * Completed". A class named only `Event` or `ActionEvent` keeps it.
     */
    public function trackAs(): string
    {
        $basename = class_basename(Str::before(static::class, '@anonymous'));

        foreach (['ActionEvent', 'Event'] as $suffix) {
            if (str_ends_with($basename, $suffix)) {
                $name = substr($basename, 0, -strlen($suffix));

                return Str::headline($name === '' ? $basename : $name);
            }
        }

        return Str::headline($basename);
    }

    /**
     * @return array<string, mixed>
     */
    public function trackProperties(): array
    {
        return [];
    }

    /**
     * A public `actor` property holding an Authenticatable, then a public
     * `user` one, then the signed-in user, then null. Non-public, static and
     * uninitialized properties are skipped.
     */
    public function trackUser(): ?Authenticatable
    {
        $event = new ReflectionObject($this);

        foreach (['actor', 'user'] as $name) {
            if (! $event->hasProperty($name)) {
                continue;
            }

            $property = $event->getProperty($name);

            if (! $property->isPublic() || $property->isStatic() || ! $property->isInitialized($this)) {
                continue;
            }

            $candidate = $property->getValue($this);

            if ($candidate instanceof Authenticatable) {
                return $candidate;
            }
        }

        return auth()->user();
    }
}
