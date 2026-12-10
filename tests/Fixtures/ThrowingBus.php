<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

use Illuminate\Bus\Dispatcher;
use RuntimeException;

/**
 * A bus whose queue is down: every dispatch throws, as a lost queue
 * connection would. Swapped in with `Bus::swap(new ThrowingBus(app()))`.
 */
final class ThrowingBus extends Dispatcher
{
    public function dispatch($command): mixed
    {
        throw new RuntimeException('The queue is unavailable.');
    }
}
