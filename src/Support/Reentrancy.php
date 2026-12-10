<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Support;

/**
 * Whether Spotlight is recording or delivering right now, so nothing it
 * does there is captured again: a listener on its record events, or a
 * custom transport or formatter that dispatches a `Trackable` event or
 * calls `Spotlight::track()`, cannot loop.
 *
 * Package-wide: the TrackedEvent domain raises it to record and reads it to
 * capture, the Destination domain raises it to deliver.
 *
 * Bound as a singleton: it is the one flag for the process. `during()`
 * clears it in a `finally`, so work that throws never leaves capture off.
 */
final class Reentrancy
{
    private int $depth = 0;

    public function active(): bool
    {
        return $this->depth > 0;
    }

    /**
     * Run the work with capture off.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $work
     * @return TReturn
     */
    public function during(callable $work): mixed
    {
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->depth--;
        }
    }
}
