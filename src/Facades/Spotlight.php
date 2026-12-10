<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Spotlight's static API. Every public method of the entry point has a
 * matching `@method` line here.
 *
 * @method static \RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel|null track(string|\BackedEnum $event, array<string, mixed> $properties = [], \Illuminate\Contracts\Auth\Authenticatable|null $user = null)
 * @method static void extend(string $driver, class-string<\RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination> $formatter, array<int, string> $secretKeys = [])
 * @method static \RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry destinations()
 * @method static \RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser forget(string $userType, int|string $userId)
 * @method static \RefactorCircus\Spotlight\Testing\SpotlightFake fake()
 *
 * @see \RefactorCircus\Spotlight\Spotlight
 */
final class Spotlight extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Spotlight\Spotlight::class;
    }
}
