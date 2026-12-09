<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Support;

/**
 * Which tracked events a destination receives: its `events` filter.
 *
 * Each pattern is `*` (every event), an exact name (`Order Completed`) or a
 * prefix ending in `*` (`Order*`). Names match case-sensitively, as they are
 * stored. A destination that names no filter receives every event; an empty
 * list receives none. Delivery skips the events that match nothing and still
 * moves its cursor past them.
 *
 * Framework-free: the delivery source reads `everything`, `names` and
 * `prefixes` to filter in its query, and `matches()` checks one event.
 */
final class EventFilter
{
    /**
     * Whether every event matches.
     */
    public private(set) bool $everything = false;

    /**
     * The exact names that match.
     *
     * @var list<string>
     */
    public private(set) array $names = [];

    /**
     * The prefixes that match, without their `*`.
     *
     * @var list<string>
     */
    public private(set) array $prefixes = [];

    /**
     * @param  array<array-key, mixed>  $patterns
     */
    public function __construct(array $patterns)
    {
        foreach ($patterns as $pattern) {
            if (! is_string($pattern) || $pattern === '') {
                continue;
            }

            if ($pattern === '*') {
                $this->everything = true;
            } elseif (str_ends_with($pattern, '*')) {
                $this->prefixes[] = substr($pattern, 0, -1);
            } else {
                $this->names[] = $pattern;
            }
        }
    }

    /**
     * A filter from a destination's `events` entry: a list of patterns, one
     * pattern, or nothing, which matches every event.
     */
    public static function from(mixed $patterns): self
    {
        return match (true) {
            $patterns === null => new self(['*']),
            is_string($patterns) => new self([$patterns]),
            is_array($patterns) => new self($patterns),
            default => new self([]),
        };
    }

    public function matches(string $event): bool
    {
        if ($this->everything || in_array($event, $this->names, true)) {
            return true;
        }

        foreach ($this->prefixes as $prefix) {
            if (str_starts_with($event, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether no event can match, so a delivery has nothing to read.
     */
    public function matchesNothing(): bool
    {
        return ! $this->everything && $this->names === [] && $this->prefixes === [];
    }
}
