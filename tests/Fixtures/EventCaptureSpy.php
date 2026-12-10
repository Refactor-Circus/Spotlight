<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

/**
 * Bound in place of `EventCapture` to count how often Spotlight's listeners
 * run, so a test can prove an unrelated event never reaches them.
 */
final class EventCaptureSpy
{
    public int $calls = 0;

    public function handleTrackable(object $event): void
    {
        $this->calls++;
    }

    public function handleMapped(object $event): void
    {
        $this->calls++;
    }
}
