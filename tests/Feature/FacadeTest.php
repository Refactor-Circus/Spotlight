<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Enums\TrackedEventName;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Spotlight as SpotlightEntryPoint;
use RefactorCircus\Spotlight\Testing\SpotlightFake;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;

/*
 * The facade (criterion 36): its `@method` lines are the static API IDEs and
 * PHPStan see, so each must match the entry point's public method exactly:
 * the same methods, parameter names, order, types, defaults and return type.
 */

/**
 * Split a list on commas that are not inside `<...>` or `(...)`.
 *
 * @return list<string>
 */
function facadeSplit(string $list): array
{
    $parts = [];
    $depth = 0;
    $current = '';

    foreach (str_split($list) as $char) {
        $depth += match ($char) {
            '<', '(' => 1,
            '>', ')' => -1,
            default => 0,
        };

        if ($char === ',' && $depth === 0) {
            $parts[] = trim($current);
            $current = '';

            continue;
        }

        $current .= $char;
    }

    return trim($current) === '' ? $parts : [...$parts, trim($current)];
}

/**
 * A type as PHP declares it: generics dropped, `class-string` as `string`,
 * no leading backslash, nullable as `|null`, union members sorted.
 */
function facadeType(string $type): string
{
    while (preg_match('/<[^<>]*>/', $type) === 1) {
        $type = (string) preg_replace('/<[^<>]*>/', '', $type);
    }

    $type = str_starts_with($type, '?') ? substr($type, 1).'|null' : $type;

    $members = array_map(
        fn (string $member): string => strtolower(ltrim($member, '\\')) === 'class-string' ? 'string' : ltrim($member, '\\'),
        explode('|', $type),
    );

    sort($members);

    return implode('|', $members);
}

/**
 * The facade's `@method` lines, by method name.
 *
 * @return array<string, array{return: string, parameters: list<array{type: string, name: string, default: string|null}>}>
 */
function facadeMethods(): array
{
    preg_match_all('/@method\s+static\s+(\S+)\s+(\w+)\((.*)\)\s*$/m', (string) (new ReflectionClass(Spotlight::class))->getDocComment(), $lines, PREG_SET_ORDER);

    $methods = [];

    foreach ($lines as [, $return, $name, $parameters]) {
        $methods[$name] = [
            'return' => facadeType($return),
            'parameters' => array_map(function (string $parameter): array {
                preg_match('/^(.+?)\s+\$(\w+)(?:\s*=\s*(.+))?$/', $parameter, $parts);

                return ['type' => facadeType($parts[1] ?? ''), 'name' => $parts[2] ?? '', 'default' => isset($parts[3]) ? trim($parts[3]) : null];
            }, facadeSplit($parameters)),
        ];
    }

    return $methods;
}

/**
 * A default value as a docblock writes it.
 */
function facadeDefault(ReflectionParameter $parameter): ?string
{
    if (! $parameter->isDefaultValueAvailable()) {
        return null;
    }

    return match (true) {
        $parameter->getDefaultValue() === null => 'null',
        $parameter->getDefaultValue() === [] => '[]',
        default => var_export($parameter->getDefaultValue(), true),
    };
}

/**
 * The entry point's public API, as facadeMethods() shapes it.
 *
 * @return array<string, array{return: string, parameters: list<array{type: string, name: string, default: string|null}>}>
 */
function entryPointMethods(): array
{
    $methods = [];

    foreach ((new ReflectionClass(SpotlightEntryPoint::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isConstructor() || $method->isStatic()) {
            continue;
        }

        $methods[$method->getName()] = [
            'return' => facadeType((string) $method->getReturnType()),
            'parameters' => array_map(fn (ReflectionParameter $parameter): array => [
                'type' => facadeType((string) $parameter->getType()),
                'name' => $parameter->getName(),
                'default' => facadeDefault($parameter),
            ], $method->getParameters()),
        ];
    }

    return $methods;
}

it('exposes track, extend, destinations, forget and fake', function (): void {
    expect(array_keys(entryPointMethods()))->toEqualCanonicalizing(['track', 'extend', 'destinations', 'forget', 'fake']);
});

it('has one @method line for each public method of the entry point, and no other', function (): void {
    expect(array_keys(facadeMethods()))->toEqualCanonicalizing(array_keys(entryPointMethods()));
});

it('documents each method with the entry point\'s exact signature', function (string $method): void {
    expect(facadeMethods()[$method] ?? null)->toBe(entryPointMethods()[$method]);
})->with(['track', 'extend', 'destinations', 'forget', 'fake']);

it('documents track() as criterion 36 states it', function (): void {
    expect((string) (new ReflectionClass(Spotlight::class))->getDocComment())
        ->toContain('@method static \RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel|null track(string|\BackedEnum $event, array<string, mixed> $properties = [], \Illuminate\Contracts\Auth\Authenticatable|null $user = null)')
        ->toContain('@method static \RefactorCircus\Spotlight\Testing\SpotlightFake fake()')
        ->toContain('@see \RefactorCircus\Spotlight\Spotlight');
});

it('stores a BackedEnum name as its value', function (): void {
    $tracked = Spotlight::track(TrackedEventName::ProductAddedToWishlist, ['sku' => 'A-1'], Capture::user());

    expect($tracked?->event)->toBe('Product Added to Wishlist')
        ->and(Capture::rows()[0]->event)->toBe('Product Added to Wishlist');
});

it('passes a BackedEnum name to the fake as its value too', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track(TrackedEventName::CartShared, [], Capture::user());

    $fake->assertTracked('Cart Shared');
    $fake->assertTracked(TrackedEventName::CartShared);
});

it('returns a fresh fake from fake(), bound in the container', function (): void {
    $first = Spotlight::fake();
    $second = Spotlight::fake();

    expect($first)->toBeInstanceOf(SpotlightFake::class)
        ->and($second)->not->toBe($first)
        ->and(app(SpotlightFake::class))->toBe($second);
});
