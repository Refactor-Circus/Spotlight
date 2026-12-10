<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Polycart;

use RuntimeException;

/**
 * A mapped event's properties resolver that fails: capture must report it
 * and store nothing.
 */
final class ThrowingCartProperties
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(object $event): array
    {
        throw new RuntimeException('The cart could not be described.');
    }
}
