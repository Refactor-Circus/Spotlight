<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Tracking;

use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

/**
 * An event about a calendar event: only the one trailing suffix comes off.
 */
final class CalendarEventEvent implements Trackable
{
    use TracksEvent;
}
