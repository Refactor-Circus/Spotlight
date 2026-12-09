<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Domains\Destination\Support\EventFilter;

/*
 * A destination's `events` filter (criterion 21): `*`, exact names and
 * `Prefix*`. Events that match none are skipped.
 */

it('matches an event against a destination filter', function (array $patterns, string $event, bool $matches): void {
    expect(EventFilter::from($patterns)->matches($event))->toBe($matches);
})->with([
    'everything' => [['*'], 'Order Completed', true],
    'an exact name' => [['Order Completed'], 'Order Completed', true],
    'an exact name is case-sensitive' => [['Order Completed'], 'order completed', false],
    'an exact name is whole' => [['Order'], 'Order Completed', false],
    'a prefix' => [['Order*'], 'Order Completed', true],
    'a prefix matches the bare prefix' => [['Order*'], 'Order', true],
    'a prefix of another event' => [['Order*'], 'Product Viewed', false],
    'one of several' => [['Product Viewed', 'Order*'], 'Product Viewed', true],
    'a non-match' => [['Product Viewed', 'Cart*'], 'Order Completed', false],
    'no patterns match nothing' => [[], 'Order Completed', false],
]);

it('reads a single pattern given as a string', function (): void {
    expect(EventFilter::from('Order*')->matches('Order Completed'))->toBeTrue()
        ->and(EventFilter::from('Order*')->matches('Cart Viewed'))->toBeFalse();
});

it('matches everything when the destination names no filter', function (): void {
    expect(EventFilter::from(null)->matches('Anything At All'))->toBeTrue()
        ->and(EventFilter::from(null)->everything)->toBeTrue();
});

it('ignores patterns that are not strings', function (): void {
    $filter = EventFilter::from(['Order Completed', 42, null, '']);

    expect($filter->names)->toBe(['Order Completed'])
        ->and($filter->prefixes)->toBe([])
        ->and($filter->everything)->toBeFalse();
});

it('exposes its exact names and prefixes for a query', function (): void {
    $filter = EventFilter::from(['Product Viewed', 'Order*', 'Cart*']);

    expect($filter->everything)->toBeFalse()
        ->and($filter->names)->toBe(['Product Viewed'])
        ->and($filter->prefixes)->toBe(['Order', 'Cart'])
        ->and($filter->matchesNothing())->toBeFalse()
        ->and(EventFilter::from([])->matchesNothing())->toBeTrue();
});
