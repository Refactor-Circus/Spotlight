<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Spotlight as SpotlightEntryPoint;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations\WebhookFormatter;

/*
 * The delivery half of the entry point (criteria 26, 36; D-025):
 * Spotlight::extend() registers a formatter and Spotlight::destinations()
 * returns the DestinationRegistry singleton.
 */

it('returns the destination registry singleton from destinations()', function (): void {
    $registry = Spotlight::destinations();

    expect($registry)->toBeInstanceOf(DestinationRegistry::class)
        ->and($registry)->toBe(app(DestinationRegistry::class))
        ->and(app(SpotlightEntryPoint::class)->destinations())->toBe($registry);
});

it('lists the configured destinations through destinations()', function (): void {
    Destinations::configure([
        'segment' => ['driver' => 'segment', 'write_key' => 'key'],
        'logs' => ['driver' => 'log'],
    ]);

    expect(Spotlight::destinations()->names())->toBe(['segment', 'logs'])
        ->and(Spotlight::destinations()->channel('logs'))->toBe('spotlight.logs');
});

it('sees a formatter registered with extend() through destinations()', function (): void {
    Spotlight::extend('webhook', WebhookFormatter::class);

    Destinations::configure(['hooks' => ['driver' => 'webhook', 'url' => 'https://hooks.test/spotlight']]);

    expect(Spotlight::destinations()->hasDriver('webhook'))->toBeTrue()
        ->and(Spotlight::destinations()->resolve('hooks'))->toBeInstanceOf(WebhookFormatter::class);
});

it('documents extend() and destinations() on the facade', function (): void {
    $docblock = (string) (new ReflectionClass(Spotlight::class))->getDocComment();

    expect($docblock)
        ->toContain('@method static void extend(string $driver, class-string<\RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination> $formatter, array<int, string> $secretKeys = [])')
        ->toContain('@method static \RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry destinations()');

    $method = new ReflectionMethod(SpotlightEntryPoint::class, 'destinations');

    expect($method->getNumberOfParameters())->toBe(0)
        ->and((string) $method->getReturnType())->toBe(DestinationRegistry::class);
});
