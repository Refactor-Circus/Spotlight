<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Tracking;

use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

final class CheckoutCompletedActionEvent implements Trackable
{
    use TracksEvent;
}
